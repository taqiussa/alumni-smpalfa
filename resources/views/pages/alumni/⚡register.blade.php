<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.public'), Title('Daftar Alumni Bercerita')] class extends Component {};
?>

<main class="min-h-screen bg-slate-50 py-8 sm:py-10">
    <div class="mx-auto max-w-2xl px-4">
        <a href="{{ route('home') }}" class="text-sm font-semibold text-primary-dark hover:text-primary">← Alumni Bercerita</a>
        <h1 class="mt-4 text-3xl font-bold text-slate-900">Pendaftaran karya</h1>
        <p class="mt-2 text-slate-600">Lengkapi data dan unggah video karya Anda.</p>

        <form id="alumni-registration-form" x-data="alumniVideoRegistration()" @submit.prevent="submit" class="mt-6 space-y-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input name="nama_lengkap" label="Nama lengkap" required />
                <flux:input name="tahun_kelulusan" label="Tahun kelulusan" type="number" required />
                <flux:input name="whatsapp" label="Nomor WhatsApp" required />
                <flux:input name="domisili" label="Domisili" required />
            </div>
            <flux:select name="status" label="Status" required><option value="">Pilih status</option><option>Pelajar</option><option>Mahasiswa</option><option>Bekerja</option><option>Lainnya</option></flux:select>
            <flux:select name="platform_sosial" label="Platform" required><option value="">Pilih platform</option><option value="instagram">Instagram</option><option value="tiktok">TikTok</option><option value="keduanya">Instagram & TikTok</option></flux:select>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input name="username_instagram" label="Username Instagram (opsional)" />
                <flux:input name="link_instagram" label="Link Instagram (opsional)" type="url" />
                <flux:input name="username_tiktok" label="Username TikTok (opsional)" />
                <flux:input name="link_tiktok" label="Link TikTok (opsional)" type="url" />
            </div>
            <div class="space-y-2">
                <label for="alumni-video" class="text-sm font-medium text-slate-700">Video asli MP4/MOV (maks. 100 MB)</label>
                <input id="alumni-video" x-ref="video" name="video" type="file" accept="video/mp4,video/quicktime,.mp4,.mov" required class="block w-full rounded-lg border border-slate-500 bg-white p-2 text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-primary-light/20 file:px-3 file:py-1.5 file:font-medium file:text-primary-dark hover:border-slate-600 focus:border-primary-dark focus:ring-2 focus:ring-primary-dark/30" :disabled="loading" />
            </div>
            <flux:checkbox name="keaslian" value="1" label="Saya menyatakan karya ini asli." required />
            <flux:checkbox name="persetujuan_publikasi" value="1" label="Saya menyetujui publikasi karya." required />
            <flux:checkbox name="patuh_ketentuan" value="1" label="Saya mematuhi ketentuan program." required />
            <div x-show="loading" x-cloak class="space-y-2 rounded-xl border border-primary-light bg-primary-light/15 p-4 text-sm text-slate-700">
                <div class="flex items-center gap-2" role="status">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="size-5 shrink-0 text-primary-dark motion-safe:animate-spin">
                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" class="opacity-25" />
                        <path d="M12 3a9 9 0 0 1 9 9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                    </svg>
                    <span class="font-semibold" x-text="status"></span>
                </div>
                <div x-show="phase === 'uploading' && progress !== null" class="flex items-center gap-3">
                    <progress aria-label="Progres unggah video" class="h-2 min-w-0 flex-1 accent-primary-dark" max="100" :value="progress ?? 0"></progress>
                    <span aria-hidden="true" class="min-w-10 text-right font-semibold tabular-nums" x-text="progress + '%'"></span>
                </div>
                <p>Jangan tutup halaman ini sampai pendaftaran selesai.</p>
            </div>
            <p x-show="error" x-cloak role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700" x-text="error"></p>
            <div class="flex flex-wrap gap-3">
                <flux:button type="submit" variant="primary" x-bind:disabled="loading">
                    <span x-text="loading ? 'Sedang diproses…' : 'Kirim pendaftaran'">Kirim pendaftaran</span>
                </flux:button>
                <flux:button type="button" variant="ghost" x-show="phase === 'uploading'" x-cloak @click="cancel">Batalkan upload</flux:button>
            </div>
        </form>
    </div>

    @script
        <script>
            Alpine.data('alumniVideoRegistration', () => ({
                loading: false, phase: 'idle', progress: null, status: '', error: '', xhr: null, upload: null,
                async submit(event) {
                    if (this.loading) return;

                    const form = event.currentTarget;
                    const file = this.$refs.video.files[0];
                    this.error = '';
                    if (!form.reportValidity() || !file) return;

                    const registration = Object.fromEntries(new FormData(form).entries());
                    delete registration.video;
                    this.loading = true;
                    this.phase = 'preparing';
                    this.progress = null;
                    this.status = 'Memeriksa video…';

                    try {
                        if (!this.isSupportedVideo(file) || !await this.hasExpectedFileSignature(file)) {
                            throw new Error('Pilih video MP4 atau MOV yang valid.');
                        }

                        this.status = 'Menyiapkan unggahan…';
                        this.upload = await this.requestJson(@js(route('alumni.registration.presign')), { file_name: file.name, content_type: file.type, size: file.size });

                        registration.upload_token = this.upload.upload_token;
                        registration.object_key = this.upload.object_key;
                        const result = await this.uploadAndConfirm(file, registration);
                        window.location.assign(result.redirect_url);
                    } catch (error) {
                        if (this.phase === 'saving') this.xhr?.abort();
                        if (this.upload) {
                            this.phase = 'cleaning';
                            this.status = 'Membersihkan unggahan…';
                            try {
                                await this.cleanup();
                            } catch {
                                // A cleanup failure must not keep the form locked.
                            }
                        }

                        this.error = error.message || 'Pendaftaran tidak dapat diproses.';
                        this.loading = false;
                        this.phase = 'idle';
                        this.progress = null;
                        this.status = '';
                        this.upload = null;
                    }
                },
                isSupportedVideo(file) {
                    const extension = file.name.split('.').pop()?.toLowerCase();
                    return file.size > 0 && file.size <= 104857600 && ['mp4', 'mov'].includes(extension) && ({ mp4: 'video/mp4', mov: 'video/quicktime' })[extension] === file.type;
                },
                async hasExpectedFileSignature(file) {
                    const bytes = new Uint8Array(await file.slice(0, 4096).arrayBuffer()); const extension = file.name.split('.').pop()?.toLowerCase();
                    for (let offset = 0; offset + 16 <= bytes.length;) {
                        const size = (bytes[offset] << 24) | (bytes[offset + 1] << 16) | (bytes[offset + 2] << 8) | bytes[offset + 3]; const type = String.fromCharCode(...bytes.slice(offset + 4, offset + 8));
                        if (type === 'ftyp') { const brand = String.fromCharCode(...bytes.slice(offset + 8, offset + 12)); return extension === 'mov' ? brand === 'qt  ' : ['isom', 'iso2', 'avc1', 'mp41', 'mp42', 'M4V ', 'dash', 'MSNV'].includes(brand); }
                        if (size < 8) return false; offset += size;
                    }
                    return false;
                },
                requestJson(url, body) {
                    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) }, body: JSON.stringify(body) }).then(async response => {
                        const payload = await response.json(); if (!response.ok) throw new Error(payload.errors ? Object.values(payload.errors).flat().join(' ') : (payload.message || 'Permintaan gagal.')); return payload;
                    });
                },
                async uploadAndConfirm(file, registration) {
                    const confirmUrl = @js(route('alumni.registration.confirm'));
                    this.phase = 'uploading';
                    this.status = 'Mengunggah video…';

                    let sent;
                    const bodySent = new Promise(resolve => { sent = resolve; });
                    const put = this.uploadToS3(this.upload, file, sent);
                    const putComplete = put.then(() => 'complete');
                    let stage = await Promise.race([putComplete, bodySent]);

                    this.phase = 'saving';
                    this.status = 'Memeriksa video dan menyimpan pendaftaran…';

                    // Start once the browser has sent the body, but let the server verify the object.
                    if (stage !== 'complete') {
                        for (const delay of [1000, 2000, 4000]) {
                            const result = await this.requestJson(confirmUrl, { ...registration, wait_for_storage: true });
                            if (result.status !== 'pending_storage') return result;

                            this.status = 'Menunggu penyimpanan menerima video…';
                            stage = await Promise.race([putComplete, new Promise(resolve => setTimeout(resolve, delay))]);
                            if (stage === 'complete') break;
                        }
                    }

                    await putComplete;
                    this.status = 'Video terunggah. Menyimpan pendaftaran…';
                    return this.requestJson(confirmUrl, registration);
                },
                uploadToS3(upload, file, onBodySent) {
                    return new Promise((resolve, reject) => {
                        const xhr = new XMLHttpRequest();
                        this.xhr = xhr;
                        xhr.open('PUT', upload.upload_url, true);
                        xhr.timeout = 300000;
                        Object.entries(upload.headers).forEach(([name, value]) => xhr.setRequestHeader(name, value));

                        xhr.upload.onprogress = event => {
                            if (event.lengthComputable && event.total > 0) {
                                this.progress = Math.floor((event.loaded / event.total) * 100);
                            }
                        };
                        xhr.upload.onload = () => onBodySent();
                        xhr.onloadend = () => { this.xhr = null; };
                        xhr.onload = () => xhr.status >= 200 && xhr.status < 300
                            ? resolve()
                            : reject(new Error(`Upload ke penyimpanan gagal (HTTP ${xhr.status}).`));
                        xhr.onerror = () => reject(new Error('Koneksi langsung ke penyimpanan gagal.'));
                        xhr.ontimeout = () => reject(new Error('Waktu upload habis. Silakan coba lagi.'));
                        xhr.onabort = () => reject(new Error('Upload video dibatalkan.'));
                        xhr.send(file);
                    });
                },
                cancel() {
                    if (this.phase === 'uploading') this.xhr?.abort();
                },
                async cleanup() {
                    if (!this.upload) return;
                    const controller = new AbortController();
                    const timeout = setTimeout(() => controller.abort(), 5000);
                    try {
                        await fetch(@js(route('alumni.registration.cancel')), { method: 'DELETE', credentials: 'same-origin', keepalive: true, signal: controller.signal, headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) }, body: JSON.stringify({ upload_token: this.upload.upload_token, object_key: this.upload.object_key }) });
                    } finally {
                        clearTimeout(timeout);
                    }
                },
            }));
        </script>
    @endscript
</main>
