#!/bin/sh
# AP-24: release-manifest.json einer Release – Version, Commit, Image-Digests je Variante und Prüfsummen der
# Lockfiles. Der Updater zieht nur das hier genannte Digest (unbekannte Images werden nicht automatisch
# aktualisiert); die Release-Pipeline erzeugt das Manifest erst nach Schwachstellenprüfung und Signatur.
# Aufruf: release-manifest.sh <version> <commit> <image> <digest-standard> <digest-noocr>
set -eu

[ $# -eq 5 ] || { echo "Aufruf: $0 <version> <commit> <image> <digest-standard> <digest-noocr>" >&2; exit 2; }
version=$1
commit=$2
image=$3
digest_standard=$4
digest_noocr=$5

printf '%s\n' "$version" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$' || { echo "Version ungültig: $version" >&2; exit 2; }
printf '%s\n' "$commit" | grep -Eq '^[0-9a-f]{40}$' || { echo "Commit ungültig: $commit" >&2; exit 2; }
printf '%s\n' "$image" | grep -Eq '^[a-z0-9.-]+(/[a-z0-9._-]+)+$' || { echo "Image ungültig (Kleinbuchstaben, ohne Tag): $image" >&2; exit 2; }
for d in "$digest_standard" "$digest_noocr"; do
    printf '%s\n' "$d" | grep -Eq '^sha256:[0-9a-f]{64}$' || { echo "Digest ungültig: $d" >&2; exit 2; }
done

pruefsumme() {
    if [ -f "$1" ]; then sha256sum "$1" | cut -d' ' -f1; else printf ''; fi
}

jq -n \
    --arg version "$version" --arg commit "$commit" --arg image "$image" \
    --arg ds "$digest_standard" --arg dn "$digest_noocr" \
    --arg composer "$(pruefsumme composer.lock)" --arg npm "$(pruefsumme package-lock.json)" \
    '{
        schema: 1,
        version: $version,
        commit: $commit,
        image: $image,
        images: {
            standard: {tag: $version, digest: $ds},
            noocr: {tag: ($version + "-noocr"), digest: $dn}
        },
        lockfiles: {"composer.lock": $composer, "package-lock.json": $npm}
    }'
