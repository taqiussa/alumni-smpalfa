<?php

use App\Models\AlumniKriteria;
use App\Models\AlumniPenilaian;
use App\Models\AlumniPeserta;
use App\Models\AlumniVideo;
use App\Models\User;
use App\Services\AlumniScoringService;
use App\Services\AlumniVideoStorage;
use App\Services\AlumniWorkflowService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function alumniParticipant(array $attributes = []): AlumniPeserta
{
    return AlumniPeserta::factory()->create($attributes);
}

function alumniParticipantWithVideo(array $attributes = []): AlumniPeserta
{
    $peserta = alumniParticipant($attributes);
    AlumniVideo::create(['peserta_id' => $peserta->id, 'versi' => 1, 'object_key' => 'test/'.$peserta->id.'.mp4',
        'original_name' => 'cerita.mp4', 'mime_type' => 'video/mp4', 'ukuran' => 1234, 'aktif' => true, 'uploaded_at' => now()]);

    return $peserta;
}

test('a participant with video can be published and scored without curation; scores are idempotent', function (): void {
    $actor = User::factory()->create();
    $peserta = alumniParticipantWithVideo(['status_kurasi' => 'menunggu']);
    $workflow = app(AlumniWorkflowService::class);
    $workflow->publish($peserta, $actor->id, 'Instagram', 'https://instagram.example.test/p/1');
    $workflow->score($peserta, $actor->id, ['materi' => 87.5, 'artikulasi' => 80, 'editing' => 100]);
    $workflow->score($peserta, $actor->id, ['materi' => 90, 'artikulasi' => 80, 'editing' => 100]);

    expect($peserta->refresh()->status_publikasi)->toBe('sudah')->and($peserta->status_penilaian)->toBe('sudah')
        ->and($peserta->status_kurasi)->toBe('menunggu')
        ->and($peserta->penilaian()->count())->toBe(3);
    expect(AlumniKriteria::where('periode', $peserta->periode)->orderBy('urutan')->pluck('nama')->all())->toEqual(array_values(AlumniScoringService::CRITERIA));
    $summary = app(AlumniScoringService::class)->summary($peserta->load('penilaian.kriteria'));
    expect($summary['total'])->toBe(270.0)->and($summary['juri'])->toBe(1);
    $this->assertDatabaseHas('alumni_publikasi', ['peserta_id' => $peserta->id, 'status' => 'dipublikasikan']);
    $this->assertDatabaseHas('alumni_audit_log', ['event' => 'alumni.scored', 'auditable_id' => $peserta->id]);
});

test('invalid assessments never persist; zero is a valid score; no-video participant is rejected', function (): void {
    $actor = User::factory()->create();
    $peserta = alumniParticipantWithVideo();
    $workflow = app(AlumniWorkflowService::class);
    foreach ([['materi' => 90, 'artikulasi' => 101, 'editing' => 80], [], ['materi' => null], ['materi' => 'invalid', 'artikulasi' => 80, 'editing' => 80], ['materi' => 88.123, 'artikulasi' => 80, 'editing' => 80], ['materi' => 80, 'artikulasi' => 80, 'editing' => -1], ['materi' => 80, 'artikulasi' => 80, 'editing' => 80, 'unknown' => 90]] as $bad) {
        expect(fn () => $workflow->score($peserta, $actor->id, $bad))->toThrow(ValidationException::class);
    }
    expect($peserta->penilaian()->count())->toBe(0);
    $workflow->score($peserta, $actor->id, ['materi' => 0, 'artikulasi' => 0, 'editing' => 0]);
    expect(app(AlumniScoringService::class)->summary($peserta->load('penilaian.kriteria'))['total'])->toBe(0.0);
    $without = alumniParticipant();
    expect(fn () => $workflow->score($without, $actor->id, ['materi' => 100, 'artikulasi' => 100, 'editing' => 100]))->toThrow(ValidationException::class)
        ->and(fn () => $workflow->publish($without, $actor->id, null, null))->toThrow(ValidationException::class);
});

test('ranking sums three aspects and averages completed judges, isolates periods, preserves legacy data and shares tied ranks', function (): void {
    $juri = User::factory()->create();
    $juri2 = User::factory()->create();
    $first = alumniParticipantWithVideo(['periode' => '2027/2028', 'nama_lengkap' => 'Peserta A']);
    $second = alumniParticipantWithVideo(['periode' => '2027/2028', 'nama_lengkap' => 'Peserta B']);
    $third = alumniParticipantWithVideo(['periode' => '2027/2028', 'nama_lengkap' => 'Peserta C']);
    $unscored = alumniParticipantWithVideo(['periode' => '2027/2028', 'nama_lengkap' => 'Peserta Belum']);
    $other = alumniParticipantWithVideo(['periode' => '2026/2027']);
    $workflow = app(AlumniWorkflowService::class);
    $workflow->score($first, $juri->id, ['materi' => 100, 'artikulasi' => 100, 'editing' => 100]);
    $workflow->score($first, $juri2->id, ['materi' => 80, 'artikulasi' => 80, 'editing' => 80]);
    $workflow->score($second, $juri->id, ['materi' => 90, 'artikulasi' => 90, 'editing' => 90]);
    $workflow->score($third, $juri->id, ['materi' => 80, 'artikulasi' => 70, 'editing' => 60]);
    $workflow->score($other, $juri->id, ['materi' => 100, 'artikulasi' => 100, 'editing' => 100]);
    $legacy = AlumniKriteria::create(['periode' => $first->periode, 'nama' => 'Kriteria Lama', 'bobot' => 100]);
    AlumniPenilaian::create(['peserta_id' => $first->id, 'kriteria_id' => $legacy->id, 'juri_id' => $juri->id, 'nilai' => 1, 'final' => true]);
    $partial = AlumniKriteria::where('periode', $first->periode)->where('nama', AlumniScoringService::CRITERIA['materi'])->sole();
    AlumniPenilaian::create(['peserta_id' => $unscored->id, 'kriteria_id' => $partial->id, 'juri_id' => $juri->id, 'nilai' => 100, 'final' => true]);

    $rankings = app(AlumniScoringService::class)->rankings('2027/2028');
    expect($rankings->pluck('ranking')->all())->toBe([1, 1, 3])
        ->and($rankings->pluck('total')->all())->toBe([270.0, 270.0, 210.0])
        ->and($rankings->pluck('peserta.id')->all())->toBe([$first->id, $second->id, $third->id])
        ->and($rankings[0]['juri'])->toBe(2);
    $this->actingAs($juri)->get(route('alumni.results', ['periode' => '2027/2028']))
        ->assertOk()->assertSeeInOrder(['Peserta A', 'Peserta B', 'Peserta C'])->assertSee('270,00')->assertDontSee('Peserta Belum');
    $this->assertDatabaseHas('alumni_penilaian', ['kriteria_id' => $legacy->id, 'nilai' => 1]);
});

test('scoring form saves one selected aspect and retains scores of other aspects and participants', function (): void {
    $juri = User::factory()->create();
    $first = alumniParticipantWithVideo(['periode' => '2027/2028']);
    $second = alumniParticipantWithVideo(['periode' => '2027/2028']);
    $noVideo = alumniParticipant(['periode' => '2027/2028']);

    $form = Livewire::actingAs($juri)->test('pages::alumni.scoring')
        ->set('periode', '2027/2028')->assertSee($first->nama_lengkap)->assertDontSee($noVideo->nama_lengkap)
        ->set('selectedId', (string) $first->id)->assertSee('Jenis penilaian')
        ->call('save')->assertHasErrors('criterion')
        ->set('criterion', 'editing')->assertSet('nilai', null)
        ->set('nilai', 70)->call('save')->assertHasNoErrors()->assertSee('Nilai saya tersimpan (1/3)');
    expect($first->penilaian()->count())->toBe(1)
        ->and($first->refresh()->status_penilaian)->toBe('belum')
        ->and(app(AlumniScoringService::class)->rankings('2027/2028'))->toBeEmpty();

    $form->set('criterion', 'materi')->assertSet('nilai', null)
        ->set('nilai', 90)->call('save')->assertHasNoErrors()->assertSee('Nilai saya tersimpan (2/3)')
        ->set('criterion', 'artikulasi')->assertSet('nilai', null)
        ->set('nilai', 0)->call('save')->assertHasNoErrors()->assertSee('Nilai saya tersimpan (3/3)')
        ->set('criterion', 'editing')->assertSet('nilai', '70.00')
        ->set('nilai', 75)->call('save')->assertHasNoErrors()
        ->set('criterion', 'materi')->assertSet('nilai', '90.00')
        ->set('selectedId', (string) $second->id)->assertSet('criterion', 'materi')->assertSet('nilai', null)
        ->set('selectedId', (string) $first->id)->assertSet('nilai', '90.00')
        ->set('criterion', 'artikulasi')->assertSet('nilai', '0.00')
        ->set('nilai', 101)->call('save')->assertHasErrors('nilai')
        ->set('criterion', 'unknown')->set('nilai', 99)->call('save')->assertHasErrors('criterion')
        ->set('selectedId', (string) $noVideo->id)->call('save')->assertHasErrors('selectedId');

    expect($first->penilaian()->count())->toBe(3)->and($second->penilaian()->count())->toBe(0)
        ->and($first->refresh()->status_penilaian)->toBe('sudah');
    $summary = app(AlumniScoringService::class)->summary($first->load('penilaian.kriteria'));
    expect($summary['aspects'])->toEqual(['materi' => 90, 'artikulasi' => 0, 'editing' => 75])
        ->and($summary['total'])->toBe(165.0);
});

test('partial scores from another judge neither overwrite prior scores nor distort completed ranking', function (): void {
    $judge = User::factory()->create();
    $other = User::factory()->create();
    $peserta = alumniParticipantWithVideo(['periode' => '2027/2028']);
    $workflow = app(AlumniWorkflowService::class);
    $workflow->score($peserta, $judge->id, ['materi' => 90]);
    $workflow->score($peserta, $other->id, ['artikulasi' => 95, 'editing' => 100]);
    expect($peserta->refresh()->status_penilaian)->toBe('belum')
        ->and(app(AlumniScoringService::class)->summary($peserta->load('penilaian.kriteria')))->toBeNull();
    $workflow->score($peserta, $judge->id, ['artikulasi' => 80, 'editing' => 70]);
    $workflow->score($peserta, $other->id, ['editing' => 99]);
    expect($peserta->refresh()->status_penilaian)->toBe('sudah');
    $summary = app(AlumniScoringService::class)->summary($peserta->load('penilaian.kriteria'));
    expect($summary['total'])->toBe(240.0)->and($summary['juri'])->toBe(1);

    Livewire::actingAs($other)->test('pages::alumni.scoring')
        ->set('periode', '2027/2028')->set('selectedId', (string) $peserta->id)
        ->set('criterion', 'materi')->assertSet('nilai', null)
        ->set('criterion', 'artikulasi')->assertSet('nilai', '95.00')
        ->set('criterion', 'editing')->assertSet('nilai', '99.00')
        ->set('criterion', 'materi')->set('nilai', 60)->call('save')->assertHasNoErrors();
    $summary = app(AlumniScoringService::class)->summary($peserta->fresh()->load('penilaian.kriteria'));
    expect($summary['total'])->toBe(247.0)->and($summary['juri'])->toBe(2);
    expect($peserta->penilaian()->count())->toBe(6);
});

test('authenticated video download redirects the browser to a presigned S3 URL', function (): void {
    $user = User::factory()->create();
    $peserta = alumniParticipant();
    $video = AlumniVideo::query()->create(['peserta_id' => $peserta->id, 'versi' => 1, 'disk' => 'alumni_private', 'object_key' => 'alumni-bercerita/2027/original/video.mp4', 'original_name' => 'cerita.mp4', 'mime_type' => 'video/mp4', 'ukuran' => 1234, 'aktif' => true]);
    $storage = Mockery::mock(AlumniVideoStorage::class);
    $storage->shouldReceive('downloadUrl')->once()->withArgs(fn (AlumniVideo $actual, string $filename): bool => $actual->is($video) && str_ends_with($filename, '.mp4'))->andReturn('https://s3.example.test/presigned-download');
    app()->instance(AlumniVideoStorage::class, $storage);

    $this->actingAs($user)->get(route('alumni.video.download', $video))->assertRedirect('https://s3.example.test/presigned-download');
});
