<?php
use App\Models\AlumniPeserta; use App\Services\AlumniScoringService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
new #[Layout('layouts.app'), Title('Detail Peserta Alumni')] class extends Component {
    public AlumniPeserta $peserta;
    public ?array $scoreSummary = null;
    public function mount(AlumniPeserta $peserta, AlumniScoringService $scoring): void {
        $this->peserta = $peserta->load(['activeVideo', 'publikasi', 'penilaian.kriteria']);
        $this->scoreSummary = $scoring->summary($this->peserta);
    }
};
?>
<div class="space-y-5 text-slate-700"><div class="flex flex-wrap justify-between gap-3"><div><flux:button :href="route('alumni.participants')" wire:navigate variant="ghost" size="sm">← Data Peserta</flux:button><flux:heading class="mt-2" size="xl">{{ $peserta->nama_lengkap }}</flux:heading><flux:subheading>{{ $peserta->kode_registrasi }}</flux:subheading></div><div class="flex gap-2">@if($peserta->activeVideo)<a class="rounded-lg bg-primary-dark px-3 py-2 text-sm font-medium text-white hover:bg-primary" href="{{ route('alumni.video.download',$peserta->activeVideo) }}">Unduh video</a>@endif</div></div>
<div class="grid gap-4 xl:grid-cols-3"><flux:card><flux:heading size="lg">Identitas pengirim</flux:heading><dl class="mt-4 space-y-3 text-sm"><div><dt class="text-slate-600">Angkatan</dt><dd>{{ $peserta->tahun_kelulusan }}</dd></div><div><dt class="text-slate-600">WhatsApp</dt><dd>{{ $peserta->whatsapp }}</dd></div><div><dt class="text-slate-600">Domisili</dt><dd>{{ $peserta->domisili }}</dd></div><div><dt class="text-slate-600">Status</dt><dd>{{ $peserta->status }}</dd></div><div><dt class="text-slate-600">Platform sosial</dt><dd>{{ $peserta->platform_sosial }}</dd></div><div><dt class="text-slate-600">Terdaftar</dt><dd>{{ $peserta->registered_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</dd></div></dl></flux:card>
<flux:card class="xl:col-span-2"><flux:heading size="lg">Karya video</flux:heading><div class="mt-4"><x-alumni.video-player :video="$peserta->activeVideo"/></div>@if($peserta->activeVideo)<dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3"><div><dt class="text-slate-600">Nama file</dt><dd class="break-all">{{ $peserta->activeVideo->original_name }}</dd></div><div><dt class="text-slate-600">Ukuran</dt><dd>{{ number_format($peserta->activeVideo->ukuran / 1048576, 2) }} MB</dd></div><div><dt class="text-slate-600">Format / upload</dt><dd>{{ $peserta->activeVideo->mime_type }} · {{ $peserta->activeVideo->uploaded_at->timezone('Asia/Jakarta')->format('d M Y H:i') }}</dd></div></dl>@endif</flux:card></div>
<div class="grid gap-4 xl:grid-cols-2">
    <flux:card><flux:heading size="lg">Status pengelolaan</flux:heading><dl class="mt-4 space-y-3 text-sm">
        <div class="flex justify-between"><span>Publikasi</span><x-alumni.status-badge :status="$peserta->status_publikasi"/></div>
        <div class="flex justify-between"><span>Penilaian</span><x-alumni.status-badge :status="$scoreSummary ? 'sudah' : 'belum'"/></div>
    </dl><div class="mt-4 flex flex-wrap gap-2">
        <flux:button size="sm" :href="route('alumni.publications')" wire:navigate>Publikasi</flux:button>
        <flux:button size="sm" :href="route('alumni.scoring', ['periode' => $peserta->periode, 'peserta' => $peserta->id])" wire:navigate>Penilaian</flux:button>
        <flux:button size="sm" :href="route('alumni.results', ['periode' => $peserta->periode])" wire:navigate>Hasil Penilaian</flux:button>
    </div></flux:card>
    <flux:card><flux:heading size="lg">Hasil penilaian</flux:heading>
        @if($scoreSummary)
            <p class="mt-2 text-lg font-bold text-primary-dark">Jumlah nilai: {{ number_format($scoreSummary['total'], 2, ',', '.') }} / 300</p>
            <p class="text-sm text-slate-600">{{ $scoreSummary['juri'] }} juri</p>
            <div class="mt-4 space-y-2 text-sm">
                @foreach(AlumniScoringService::CRITERIA as $key => $name)
                    <div class="flex justify-between gap-2"><span>{{ $name }}</span><strong>{{ number_format($scoreSummary['aspects'][$key], 2, ',', '.') }}</strong></div>
                @endforeach
            </div>
        @else<p class="mt-3 text-sm text-slate-600">Belum ada penilaian lengkap.</p>@endif
    </flux:card>
</div></div>
