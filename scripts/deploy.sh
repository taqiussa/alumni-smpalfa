#!/usr/bin/env bash
# Deploy dari laptop: bash scripts/deploy.sh
# Di sekolah: SSH_HOST=alfaoffline bash scripts/deploy.sh
# GitHub Actions tidak dijalankan.
set -Eeuo pipefail
umask 077
fail() { printf '%s\n' "$*" >&2; exit 1; }

[[ $# -eq 0 ]] || fail 'Usage: SSH_HOST=alfatail bash scripts/deploy.sh'
for cmd in git podman ssh tar mktemp; do
  command -v "$cmd" >/dev/null || fail "Command tidak tersedia: $cmd"
done
cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
[[ $(git symbolic-ref --quiet --short HEAD) == main ]] ||
  fail 'Deploy hanya dari branch main.'
[[ -z $(git status --porcelain --untracked-files=all) ]] ||
  fail 'Working tree belum bersih; commit/simpan perubahan sebelum deploy.'
# Jangan deploy dari origin yang berbeda atau dari commit lokal yang belum dipush.
origin=$(git remote get-url origin)
case "$origin" in
  https://github.com/taqiussa/alumni-smpalfa|https://github.com/taqiussa/alumni-smpalfa.git|git@github.com:taqiussa/alumni-smpalfa.git|git@github.com:taqiussa/alumni-smpalfa|ssh://git@github.com/taqiussa/alumni-smpalfa.git|ssh://git@github.com/taqiussa/alumni-smpalfa) ;;
  *) fail 'Origin bukan repository produksi yang diharapkan.' ;;
esac
before=$(git rev-parse HEAD:scripts/deploy.sh)
git pull --ff-only origin main
revision=$(git rev-parse HEAD)
[[ $revision == "$(git rev-parse refs/remotes/origin/main)" ]] ||
  fail 'HEAD harus sama persis dengan origin/main.'
[[ -z $(git status --porcelain --untracked-files=all) ]] ||
  fail 'Working tree berubah saat pull.'
[[ $before == "$(git rev-parse HEAD:scripts/deploy.sh)" ]] ||
  fail 'Helper berubah saat pull; jalankan ulang bash scripts/deploy.sh.'

host=${SSH_HOST:-alfatail}
[[ $host == alfatail || $host == alfaoffline ]] ||
  fail 'SSH_HOST harus alfatail atau alfaoffline.'
# Gunakan konfigurasi login Podman persisten jika tersedia; jangan baca kredensial.
if [[ -z ${REGISTRY_AUTH_FILE:-} && -r $HOME/.config/containers/auth.json ]]; then
  export REGISTRY_AUTH_FILE="$HOME/.config/containers/auth.json"
fi
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
mkdir "$work/context"
# Build dari snapshot Git saja: file .env, upload, vendor lokal dan file ignored
# dari checkout tidak masuk build context.
git archive "$revision" | tar -xf - -C "$work/context"
image='docker.io/taqiussa/smpalfa:alumni'
printf 'Build %s (%s)\n' "$image" "$revision"
podman build --platform linux/amd64 --pull=always --no-cache \
  --iidfile "$work/image-id" -t "$image" \
  -f "$work/context/Dockerfile" "$work/context"
image_id=$(cat "$work/image-id")
[[ $image_id =~ ^(sha256:)?[a-f0-9]{64}$ ]] || fail 'Image ID hasil build tidak valid.'
# Push image ID yang dibangun, bukan tag mutable dari build lain.
podman push --digestfile "$work/digest" "$image_id" "docker://$image"
digest=$(cat "$work/digest")
[[ $digest =~ ^sha256:[a-f0-9]{64}$ ]] || fail 'Digest registry tidak valid.'
immutable="${image%:*}@$digest"
# SSH alias memuat user, port dan key. Host key tetap wajib diverifikasi.
ssh -o BatchMode=yes -o StrictHostKeyChecking=yes -o ConnectTimeout=15 "$host" \
  bash -s -- "$immutable" smpalfa_alumni < "$work/context/scripts/deploy-quadlet.sh"
