<?php

namespace App\Services;

use App\Models\AlumniPeserta;
use Illuminate\Support\Collection;

class AlumniScoringService
{
    public const CRITERIA = [
        'materi' => 'Isi materi video dan penyampaian',
        'artikulasi' => 'Artikulasi',
        'editing' => 'Editing Video',
    ];

    /** Only completed three-criterion assessments contribute to the result. */
    public function summary(AlumniPeserta $peserta): ?array
    {
        $scores = $peserta->penilaian->filter(fn ($score) => $score->final
            && $score->kriteria?->periode === $peserta->periode
            && in_array($score->kriteria?->nama, self::CRITERIA, true)
            && is_numeric($score->nilai) && $score->nilai >= 0 && $score->nilai <= 100);
        $completed = $scores->groupBy('juri_id')->map(fn (Collection $group) => $group->keyBy(fn ($score) => $score->kriteria->nama))
            ->filter(fn (Collection $group) => collect(self::CRITERIA)->every(fn ($name) => $group->has($name)));
        if ($completed->isEmpty()) {
            return null;
        }

        $aspects = collect(self::CRITERIA)->map(fn ($name) => round($completed->avg(fn ($group) => (float) $group[$name]->nilai), 2));
        // Average the total of each complete juror, not the sum of differing jury counts.
        $total = round($completed->avg(fn ($group) => collect(self::CRITERIA)->sum(fn ($name) => (float) $group[$name]->nilai)), 2);

        return ['aspects' => $aspects->all(), 'total' => $total, 'juri' => $completed->count()];
    }

    public function rankings(string $periode): Collection
    {
        $rows = AlumniPeserta::query()->where('periode', $periode)->whereHas('activeVideo')
            ->with(['penilaian' => fn ($query) => $query->where('final', true)->whereHas('kriteria', fn ($criteria) => $criteria
                ->where('periode', $periode)->whereIn('nama', array_values(self::CRITERIA)))->with('kriteria')])
            ->get(['id', 'nama_lengkap', 'kode_registrasi', 'tahun_kelulusan', 'periode'])
            ->map(function (AlumniPeserta $peserta): ?array {
                $summary = $this->summary($peserta);

                return $summary === null ? null : ['peserta' => $peserta, ...$summary];
            })->filter()->sortBy([['total', 'desc'], ['peserta.nama_lengkap', 'asc'], ['peserta.id', 'asc']])->values();

        $last = null;
        $rank = 0;

        return $rows->map(function (array $row, int $index) use (&$last, &$rank): array {
            if ($last === null || $last !== $row['total']) {
                $rank = $index + 1;
                $last = $row['total'];
            }

            return ['ranking' => $rank, ...$row];
        });
    }
}
