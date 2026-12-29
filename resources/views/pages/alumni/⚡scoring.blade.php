<?php

use App\Models\AlumniPeserta;
use App\Services\AlumniScoringService;
use App\Services\AlumniWorkflowService;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts.app'), Title('Penilaian Alumni')] class extends Component
{
    #[Url] public string $periode = '';

    #[Url(as: 'peserta')] public string $selectedId = '';

    public string $criterion = '';

    public $nilai = null;

    public function mount(): void
    {
        $this->periode = $this->periode ?: config('alumni.periode');
        $this->loadScore();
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
        $this->reset('selectedId', 'nilai');
        $this->resetValidation();
    }

    public function updatedSelectedId(): void
    {
        $this->loadScore();
    }

    public function updatedCriterion(): void
    {
        $this->loadScore();
    }

    #[Computed]
    public function savedScores(): Collection
    {
        if (! $this->selected || ! auth()->check()) {
            return collect();
        }

        return $this->selected->penilaian()->where('juri_id', auth()->id())->where('final', true)
            ->whereHas('kriteria', fn ($query) => $query->where('periode', $this->periode)->whereIn('nama', array_values(AlumniScoringService::CRITERIA)))
            ->with('kriteria')->get()->keyBy(fn ($score) => $score->kriteria->nama);
    }

    private function loadScore(): void
    {
        $this->resetValidation();
        unset($this->savedScores);
        $name = AlumniScoringService::CRITERIA[$this->criterion] ?? null;
        $this->nilai = $name === null ? null : $this->savedScores->get($name)?->nilai;
    }

    public function save(AlumniWorkflowService $workflow): void
    {
        abort_unless(auth()->check() && auth()->user()->is_active, 403);
        $this->validate(['selectedId' => ['required', 'integer']]);
        if (! $this->selected) {
            $this->addError('selectedId', 'Pilih peserta dengan video pada periode ini.');

            return;
        }

        $this->validate([
            'criterion' => ['required', Rule::in(array_keys(AlumniScoringService::CRITERIA))],
            'nilai' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
        ], [
            'criterion.required' => 'Pilih jenis penilaian.',
            'criterion.in' => 'Jenis penilaian tidak valid.',
            'nilai.required' => 'Nilai wajib diisi.',
            'nilai.numeric' => 'Nilai harus berupa angka.',
            'nilai.between' => 'Nilai harus berada antara 0 sampai 100.',
            'nilai.decimal' => 'Nilai maksimal dua angka di belakang koma.',
        ]);

        $workflow->score($this->selected, (int) auth()->id(), [$this->criterion => $this->nilai]);
        unset($this->participants, $this->selected, $this->savedScores);
        $this->loadScore();
        $this->dispatch('toast', type: 'success', message: 'Nilai berhasil disimpan.');
    }
};
?>
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><flux:heading size="xl">Penilaian Karya</flux:heading><flux:subheading>Pilih peserta dan jenis penilaian yang ingin dinilai terlebih dahulu.</flux:subheading></div>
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
                    <p class="text-sm text-slate-600">Simpan satu jenis penilaian setiap kali. Nilai yang lain tidak berubah.</p>
                    <flux:select wire:model.live="criterion" label="Jenis penilaian">
                        <option value="">Pilih jenis penilaian</option>
                        @foreach(\App\Services\AlumniScoringService::CRITERIA as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </flux:select>
                    <flux:error name="criterion"/>
                    @if(isset(\App\Services\AlumniScoringService::CRITERIA[$criterion]))
                        <div wire:key="nilai-{{ $selectedId }}-{{ $criterion }}">
                            <flux:input type="number" min="0" max="100" step="0.01" wire:model="nilai" label="Nilai (0–100)" name="nilai" required />
                            <flux:error name="nilai"/>
                        </div>
                    @endif
                    <flux:error name="score"/>
                    <div class="flex flex-wrap gap-2">
                        <flux:button type="submit" variant="primary" :disabled="!isset(\App\Services\AlumniScoringService::CRITERIA[$criterion])" wire:loading.attr="disabled" wire:target="save,criterion,selectedId,periode">Simpan Nilai</flux:button>
                    </div>
                </form>
                <div class="mt-5 space-y-2 border-t border-slate-200 pt-4">
                    <flux:heading size="sm">Nilai saya tersimpan ({{ $this->savedScores->count() }}/3)</flux:heading>
                    @foreach(\App\Services\AlumniScoringService::CRITERIA as $label)
                        <div class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2 text-sm">
                            <span class="text-slate-700">{{ $label }}</span>
                            @if($this->savedScores->has($label))
                                <strong class="shrink-0 tabular-nums text-primary-dark">{{ number_format((float) $this->savedScores->get($label)->nilai, 2, ',', '.') }}</strong>
                            @else
                                <span class="shrink-0 text-slate-500">Belum dinilai</span>
                            @endif
                        </div>
                    @endforeach
                    <p class="text-xs text-slate-600">Ranking dihitung setelah ketiga jenis penilaian lengkap. Jumlah maksimal 300.</p>
                </div>
            </flux:card>
        </div>
    @else
        <flux:card><p class="py-8 text-center text-sm text-slate-600">Pilih nama peserta untuk mulai menilai karya.</p></flux:card>
    @endif
</div>
