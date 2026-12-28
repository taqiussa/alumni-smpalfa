<?php

use App\Models\AlumniPeserta;
use App\Services\AlumniScoringService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts.app'), Title('Hasil Penilaian Alumni')] class extends Component
{
    #[Url] public string $periode = '';

    public function mount(): void
    {
        $this->periode = $this->periode ?: config('alumni.periode');
    }

    #[Computed]
    public function periods(): Collection
    {
        return AlumniPeserta::query()->distinct()->orderByDesc('periode')->pluck('periode')->push(config('alumni.periode'))->unique()->values();
    }

    #[Computed]
    public function rankings(): Collection
    {
        return app(AlumniScoringService::class)->rankings($this->periode);
    }

    #[Computed]
    public function participantsCount(): int
    {
        return AlumniPeserta::query()->where('periode', $this->periode)->whereHas('activeVideo')->count();
    }
};
?>
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><flux:heading size="xl">Hasil Penilaian</flux:heading><flux:subheading>Ranking karya Alumni Bercerita berdasarkan jumlah tiga aspek.</flux:subheading></div>
        <flux:button :href="route('alumni.scoring', ['periode' => $periode])" wire:navigate icon="star">Penilaian</flux:button>
    </div>
    <flux:card>
        <div class="grid items-end gap-3 md:grid-cols-3">
            <flux:select wire:model.live="periode" label="Periode">
                @foreach($this->periods as $period)<option value="{{ $period }}">{{ $period }}</option>@endforeach
            </flux:select>
            <div class="rounded-lg bg-slate-50 p-3"><p class="text-sm text-slate-600">Sudah dinilai lengkap</p><p class="text-xl font-bold text-primary-dark">{{ $this->rankings->count() }}</p></div>
            <div class="rounded-lg bg-slate-50 p-3"><p class="text-sm text-slate-600">Belum dinilai lengkap</p><p class="text-xl font-bold text-slate-800">{{ max(0, $this->participantsCount - $this->rankings->count()) }}</p></div>
        </div>
        <p class="mt-3 text-sm text-slate-600">Jumlah maksimal 300. Jika dinilai beberapa juri, hasil memakai rata-rata jumlah nilai juri yang telah mengisi tiga aspek. Jumlah sama mendapat peringkat sama.</p>
    </flux:card>
    <flux:card class="min-w-0">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-sm">
                <thead class="bg-slate-100 text-slate-700">
                    <tr><th class="p-3 text-center">Ranking</th><th class="p-3 text-left">Nama peserta</th><th class="p-3 text-center">Isi materi video<br>dan penyampaian</th><th class="p-3 text-center">Artikulasi</th><th class="p-3 text-center">Editing Video</th><th class="p-3 text-center">Juri</th><th class="p-3 text-center">Jumlah Nilai</th></tr>
                </thead>
                <tbody>
                    @forelse($this->rankings as $row)
                        <tr class="border-b border-slate-200" wire:key="rank-{{ $row['peserta']->id }}">
                            <td class="p-3 text-center font-bold"><span class="{{ $row['ranking'] === 1 ? 'bg-amber-100 text-amber-900' : 'bg-slate-100 text-slate-700' }} inline-flex min-w-10 justify-center rounded-full px-3 py-2">{{ $row['ranking'] }}</span></td>
                            <td class="p-3 min-w-48"><p class="font-semibold text-slate-800">{{ $row['peserta']->nama_lengkap }}</p><p class="text-xs text-slate-600">{{ $row['peserta']->kode_registrasi }}</p></td>
                            @foreach($row['aspects'] as $score)<td class="p-3 text-center tabular-nums">{{ number_format($score, 2, ',', '.') }}</td>@endforeach
                            <td class="p-3 text-center">{{ $row['juri'] }}</td>
                            <td class="p-3 text-center font-bold text-primary-dark tabular-nums">{{ number_format($row['total'], 2, ',', '.') }}</td>
                        </tr>
                    @empty<tr><td colspan="7" class="py-10 text-center text-slate-600">Belum ada penilaian lengkap pada periode ini.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
    </flux:card>
</div>
