#!/usr/bin/env bash
# Builds the signed app for the showroom tablet and puts it where the site serves it from
# (platform/resources/tableta/), with its checksum and the signature checksum the setup QR code needs.
#
# The signing key never goes into the repository. Give its place and password in the environment:
#   FP_KEYSTORE=/path/ferestrepartner-tableta.jks FP_KEYSTORE_PASSWORD=... ./build-release.sh
# Every later version must be signed with the same key, or the tablets will not accept it as an update.
set -euo pipefail
cd "$(dirname "$0")"
: "${FP_KEYSTORE:?FP_KEYSTORE lipsește (calea către fișierul .jks)}"
: "${FP_KEYSTORE_PASSWORD:?FP_KEYSTORE_PASSWORD lipsește}"
SDK="${ANDROID_HOME:-/opt/android-sdk}"
BT="$(ls -d "$SDK"/build-tools/* | sort -V | tail -1)"

gradle --no-daemon -q clean assembleRelease "$@"   # e.g. -PfpVersionCode=2
APK=app/build/outputs/apk/release/app-release.apk
"$BT/apksigner" verify "$APK"

OUT=../platform/resources/tableta
mkdir -p "$OUT"
cp "$APK" "$OUT/ferestre-partner-tableta.apk"

CERT_HEX="$("$BT/apksigner" verify --print-certs "$APK" | sed -n "s/.*certificate SHA-256 digest: //p" | sed -n 1p)"
SIG="$(python3 -c "import base64,sys; print(base64.urlsafe_b64encode(bytes.fromhex(sys.argv[1])).decode().rstrip(\"=\"))" "$CERT_HEX")"
SHA="$(sha256sum "$OUT/ferestre-partner-tableta.apk" | cut -d' ' -f1)"
BADGING="$("$BT/aapt2" dump badging "$APK" | sed -n 1p)"
CODE="$(echo "$BADGING" | sed -n "s/.*versionCode='\([0-9]*\)'.*/\1/p")"
NAME="$(echo "$BADGING" | sed -n "s/.*versionName='\([^']*\)'.*/\1/p")"

cat > "$OUT/aplicatie.json" <<JSON
{
    "version_code": $CODE,
    "version_name": "$NAME",
    "sha256": "$SHA",
    "signature": "$SIG"
}
JSON
echo "Gata: $OUT/ferestre-partner-tableta.apk, versiunea $NAME ($CODE)"
cat "$OUT/aplicatie.json"
