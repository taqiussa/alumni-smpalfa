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

test('invalid and partial assessments never persist; zero is a valid score; no-video participant is rejected', function (): void {
    $actor = User::factory()->create();
    $peserta = alumniParticipantWithVideo();
    $workflow = app(AlumniWorkflowService::class);
    foreach ([['materi' => 90, 'artikulasi' => 101, 'editing' => 80], ['materi' => 90, 'artikulasi' => 80], ['materi' => 'invalid', 'artikulasi' => 80, 'editing' => 80], ['materi' => 88.123, 'artikulasi' => 80, 'editing' => 80], ['materi' => 80, 'artikulasi' => 80, 'editing' => -1], ['materi' => 80, 'artikulasi' => 80, 'editing' => 80, 'unknown' => 90]] as $bad) {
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

test('scoring form selects the named participant and saves or reloads only the current jury scores', function (): void {
    $juri = User::factory()->create();
    $first = alumniParticipantWithVideo(['periode' => '2027/2028']);
    $second = alumniParticipantWithVideo(['periode' => '2027/2028']);
    $noVideo = alumniParticipant(['periode' => '2027/2028']);
    Livewire::actingAs($juri)->test('pages::alumni.scoring')
        ->set('periode', '2027/2028')->assertSee($first->nama_lengkap)->assertDontSee($noVideo->nama_lengkap)
        ->set('selectedId', (string) $first->id)->assertSee('Isi materi video dan penyampaian')
        ->set('scores.materi', 90)->set('scores.artikulasi', 80)->set('scores.editing', 70)
        ->call('save')->assertHasNoErrors()
        ->set('selectedId', (string) $second->id)->assertSet('scores.materi', null)
        ->set('selectedId', (string) $first->id)->assertSet('scores.materi', '90.00')
        ->set('selectedId', (string) $noVideo->id)->call('save')->assertHasErrors('selectedId');
    expect($first->penilaian()->count())->toBe(3)->and($second->penilaian()->count())->toBe(0);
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
