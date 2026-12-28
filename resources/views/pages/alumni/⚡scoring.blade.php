<?php

use App\Models\AlumniPeserta;
use App\Services\AlumniScoringService;
use App\Services\AlumniWorkflowService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts.app'), Title('Penilaian Alumni')] class extends Component
{
    #[Url] public string $periode = '';

    #[Url(as: 'peserta')] public string $selectedId = '';

    public array $scores = [];

    public function mount(): void
    {
        $this->periode = $this->periode ?: config('alumni.periode');
        $this->loadScores();
    }

    #[Computed]
    public function periods(): Collection
    {
        return AlumniPeserta::query()->distinct()->orderByDesc('periode')->pluck('periode')->push(config('alumni.periode'))->unique()->values();
    }

    #[Computed]
    public function participants(): Collection
    {
        return AlumniPeserta::query()->where('periode', $this->periode)->whereHas('activeVideo')
            ->orderBy('nama_lengkap')->orderBy('id')->get(['id', 'nama_lengkap', 'kode_registrasi', 'status_penilaian']);
    }

    #[Computed]
    public function selected(): ?AlumniPeserta
    {
        return ctype_digit($this->selectedId)
            ? AlumniPeserta::query()->where('periode', $this->periode)->whereHas('activeVideo')->with('activeVideo')->find($this->selectedId)
            : null;
    }

    public function updatedPeriode(): void
    {
        $this->reset('selectedId', 'scores');
        $this->resetValidation();
    }

    public function updatedSelectedId(): void
    {
        $this->loadScores();
    }

    private function loadScores(): void
    {
        $this->resetValidation();
        $this->scores = [];
        if (! $this->selected || ! auth()->check()) {
            return;
        }

        $previous = $this->selected->penilaian()->where('juri_id', auth()->id())->where('final', true)
            ->whereHas('kriteria', fn ($query) => $query->where('periode', $this->periode)->whereIn('nama', array_values(AlumniScoringService::CRITERIA)))
            ->with('kriteria')->get()->keyBy(fn ($score) => $score->kriteria->nama);

        foreach (AlumniScoringService::CRITERIA as $key => $name) {
            $this->scores[$key] = $previous->get($name)?->nilai;
        }
    }

    public function save(AlumniWorkflowService $workflow): void
    {
        abort_unless(auth()->check() && auth()->user()->is_active, 403);
        $this->validate(['selectedId' => ['required', 'integer']]);
        if (! $this->selected) {
            $this->addError('selectedId', 'Pilih peserta dengan video pada periode ini.');

            return;
        }

        $workflow->score($this->selected, (int) auth()->id(), $this->scores);
        unset($this->participants);
        $this->dispatch('toast', type: 'success', message: 'Nilai berhasil disimpan.');
    }
};
?>
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><flux:heading size="xl">Penilaian Karya</flux:heading><flux:subheading>Pilih nama peserta, tonton video, lalu isi tiga aspek penilaian.</flux:subheading></div>
        <flux:button :href="route('alumni.results', ['periode' => $periode])" wire:navigate icon="chart-bar">Hasil Penilaian</flux:button>
    </div>
    <flux:card>
        <div class="grid gap-4 md:grid-cols-2">
            <flux:select wire:model.live="periode" label="Periode">
                @foreach($this->periods as $period)
                    <option value="{{ $period }}">{{ $period }}</option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="selectedId" label="Nama peserta">
                <option value="">Pilih peserta</option>
                @foreach($this->participants as $participant)
                    <option value="{{ $participant->id }}" wire:key="score-option-{{ $participant->id }}">{{ $participant->nama_lengkap }} ({{ $participant->kode_registrasi }})</option>
                @endforeach
            </flux:select>
        </div>
        <flux:error name="selectedId"/>
    </flux:card>
    @if($this->selected)
        <div class="grid min-w-0 gap-4 xl:grid-cols-2" wire:key="score-participant-{{ $this->selected->id }}">
            <flux:card class="min-w-0">
                <flux:heading size="lg">{{ $this->selected->nama_lengkap }}</flux:heading>
                <p class="mb-4 text-sm text-slate-600">{{ $this->selected->kode_registrasi }}</p>
                <x-alumni.video-player :video="$this->selected->activeVideo"/>
                <flux:button class="mt-3" size="sm" :href="route('alumni.video.download', $this->selected->activeVideo)" icon="arrow-down-tray">Unduh video</flux:button>
            </flux:card>
            <flux:card class="min-w-0">
                <form wire:submit="save" class="space-y-4">
                    <flux:heading size="lg">Form Penilaian</flux:heading>
                    <p class="text-sm text-slate-600">Setiap aspek 0–100. Jumlah maksimal 300.</p>
                    @foreach(\App\Services\AlumniScoringService::CRITERIA as $key => $label)
                        <flux:input type="number" min="0" max="100" step="0.01" wire:model="scores.{{ $key }}" :label="$label" :name="'scores.'.$key" required />
                        <flux:error :name="'scores.'.$key"/>
                    @endforeach
                    <flux:error name="score"/>
                    <div class="flex flex-wrap gap-2">
                        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Simpan Nilai</flux:button>
                    </div>
                </form>
            </flux:card>
        </div>
    @else
        <flux:card><p class="py-8 text-center text-sm text-slate-600">Pilih nama peserta untuk mulai menilai karya.</p></flux:card>
    @endif
</div>
