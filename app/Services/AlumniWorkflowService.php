<?php

namespace App\Services;

use App\Models\AlumniAuditLog;
use App\Models\AlumniKriteria;
use App\Models\AlumniPenilaian;
use App\Models\AlumniPeserta;
use App\Models\AlumniPublikasi;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AlumniWorkflowService
{
    /** @param array<string, float|int|string> $scores */
    public function score(AlumniPeserta $peserta, int $juriId, array $scores): void
    {
        $validated = validator(['scores' => $scores], [
            'scores' => ['required', 'array:'.implode(',', array_keys(AlumniScoringService::CRITERIA)), 'min:1'],
            'scores.*' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
        ], [
            'scores.required' => 'Pilih jenis penilaian dan isi nilainya.',
            'scores.array' => 'Kriteria penilaian tidak valid.',
            'scores.*.required' => 'Nilai wajib diisi.',
            'scores.*.numeric' => 'Nilai harus berupa angka.',
            'scores.*.between' => 'Nilai harus berada antara 0 sampai 100.',
            'scores.*.decimal' => 'Nilai maksimal dua angka di belakang koma.',
        ])->validate()['scores'];

        DB::transaction(function () use ($juriId, $peserta, $validated): void {
            $peserta = AlumniPeserta::query()->lockForUpdate()->findOrFail($peserta->id);
            if (! $peserta->activeVideo()->exists()) {
                throw ValidationException::withMessages(['score' => 'Peserta belum memiliki karya video.']);
            }

            // Only save the submitted criteria; leave all other scores untouched.
            foreach ($validated as $key => $nilai) {
                $name = AlumniScoringService::CRITERIA[$key];
                $criterion = AlumniKriteria::query()->firstOrCreate(
                    ['periode' => $peserta->periode, 'nama' => $name],
                    ['bobot' => 1, 'urutan' => array_search($key, array_keys(AlumniScoringService::CRITERIA), true) + 1, 'aktif' => true],
                );

                AlumniPenilaian::query()->updateOrCreate(
                    ['peserta_id' => $peserta->id, 'kriteria_id' => $criterion->id, 'juri_id' => $juriId],
                    ['nilai' => $nilai, 'final' => true, 'finalized_at' => now()],
                );
            }

            // Keep the result and status consistent: a judge must complete all three criteria.
            $status = app(AlumniScoringService::class)->summary($peserta->load('penilaian.kriteria')) === null ? 'belum' : 'sudah';
            $peserta->update(['status_penilaian' => $status]);
            $this->audit('alumni.scored', $peserta, $juriId, [], ['status_penilaian' => $status, 'scores' => $validated]);
        }, 3);
    }

    public function publish(AlumniPeserta $peserta, int $userId, ?string $platform, ?string $url): void
    {
        if (! $peserta->activeVideo()->exists()) {
            throw ValidationException::withMessages(['publication' => 'Peserta belum memiliki karya video.']);
        }

        DB::transaction(function () use ($peserta, $userId, $platform, $url): void {
            AlumniPublikasi::query()->updateOrCreate(['peserta_id' => $peserta->id], [
                'user_id' => $userId,
                'status' => 'dipublikasikan',
                'platform' => $platform,
                'url_posting' => $url,
                'dipublikasikan_at' => now(),
            ]);
            $peserta->update(['status_publikasi' => 'sudah']);
            $this->audit('alumni.published', $peserta, $userId, [], ['status_publikasi' => 'sudah']);
        }, 3);
    }

    public function unpublish(AlumniPeserta $peserta, int $userId): void
    {
        if ($peserta->status_publikasi !== 'sudah') {
            throw ValidationException::withMessages(['publication' => 'Karya ini belum dipublikasikan.']);
        }

        DB::transaction(function () use ($peserta, $userId): void {
            $peserta->publikasi()->update(['status' => 'dibatalkan', 'dipublikasikan_at' => null]);
            $peserta->update(['status_publikasi' => 'belum']);
            $this->audit('alumni.unpublished', $peserta, $userId, ['status_publikasi' => 'sudah'], ['status_publikasi' => 'belum']);
        }, 3);
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after */
    private function audit(string $event, AlumniPeserta $peserta, int $userId, array $before, array $after): void
    {
        AlumniAuditLog::query()->create([
            'user_id' => $userId,
            'event' => $event,
            'auditable_type' => AlumniPeserta::class,
            'auditable_id' => $peserta->id,
            'before' => $before,
            'after' => $after,
            'ip_address' => request()->ip(),
        ]);
    }
}
