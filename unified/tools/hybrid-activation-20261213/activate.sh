#!/usr/bin/env bash
# Hybrid registration activation switch (root, on srv2145834).
#
#   activate.sh activate <candidate_dir> [--canary-ip <ip>]   switch Apache pins to a compose.php candidate
#   activate.sh verify                                         live checks (also run by activate)
#   activate.sh open-public                                    remove the canary IP restriction
#   activate.sh rollback [<backup_dir>]                        restore the pre-activation vhost (latest backup by default)
#
# The live runtime.json, the database, accounts, sessions and uploads are never
# modified: the candidate lives in its own new private directory and only the
# vhost SetEnv pins move. Any failed check restores the backup automatically.
set -Eeuo pipefail
[[ "$(hostname -s)" == srv2145834 && "$(id -u)" == 0 ]] || { echo WRONG_HOST_OR_USER; exit 1; }
BKROOT=/root/oroconnect-backups
CANARY=/etc/apache2/conf-available/oroconnect-registration-canary.conf
KEYS='OROCONNECT_UNIFIED_CONFIG|OROCONNECT_UNIFIED_CONFIG_SHA256|OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED|OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256|OROCONNECT_BASIC_VHOST'
API=https://oroconnect.tech/api/index.php

vhost_file() {
  local f; f=$(grep -lE "SetEnv[[:space:]]+OROCONNECT_UNIFIED_CONFIG[[:space:]]" /etc/apache2/sites-enabled/* 2>/dev/null | head -1)
  [[ -n $f ]] || { echo VHOST_WITH_UNIFIED_CONFIG_NOT_FOUND; exit 3; }
  readlink -f "$f"
}

get() { curl -sS -m 20 --resolve oroconnect.tech:443:127.0.0.1 -o "$2" -w '%{http_code}' "$API/$1"; }

verify() {
  local d; d=$(mktemp -d); local code
  code=$(get register/basic-capabilities "$d/cap.json") || code=000
  echo "register/basic-capabilities -> HTTP $code"; cat "$d/cap.json"; echo
  [[ $code == 200 ]] || { echo VERIFY_FAILED_CAPABILITIES_HTTP; return 1; }
  php -r '$j=json_decode(file_get_contents($argv[1]),true);$c=$j["data"]["capabilities"]??[];
    $ok=($j["success"]??0)===true&&($c["registration"]??0)===true&&($c["tesseract_ocr"]??0)===true
      &&($c["email_otp"]??0)===true&&($c["enhanced_facial_comparison"]??1)===false&&($j["data"]["facial_comparison_required"]??1)===false;
    echo $ok?"CAPABILITIES_OPEN registration=true tesseract_ocr=true email_otp=true facial=false\n":"VERIFY_FAILED_CAPABILITIES_CONTENT\n";exit($ok?0:1);' "$d/cap.json"
  # Unchanged services must keep their existing behaviour.
  [[ $(get me "$d/me") == 401 ]] && echo "me -> 401 (unchanged)" || { echo VERIFY_FAILED_AUTH_REGRESSION; return 1; }
  [[ $(get services/fees "$d/fees") == 401 ]] && echo "services/fees -> 401 (unchanged)" || { echo VERIFY_FAILED_SERVICES_REGRESSION; return 1; }
  [[ $(curl -sS -m 20 --resolve oroconnect.tech:443:127.0.0.1 -o /dev/null -w '%{http_code}' https://oroconnect.tech/) == 200 ]] \
    && echo "website / -> 200" || { echo VERIFY_FAILED_WEBSITE; return 1; }
  rm -rf "$d"
}

restore() {
  local bk=$1
  cp -a "$bk/vhost.conf" "$(cat "$bk/vhost.path")"
  if [[ -f $bk/canary.absent ]]; then a2disconf -q oroconnect-registration-canary >/dev/null 2>&1 || true; rm -f "$CANARY"; fi
  apache2ctl configtest && systemctl reload apache2
  echo "ROLLED_BACK from $bk"
}

case "${1:-}" in
 activate)
  CAND=$(readlink -f "${2:?candidate dir}"); shift 2
  CANARY_IP=""; [[ "${1:-}" == --canary-ip ]] && CANARY_IP="${2:?ip}"
  for f in runtime.json release.json source-manifest.sha256 apache-env.conf; do [[ -f $CAND/$f ]] || { echo "CANDIDATE_INCOMPLETE $f"; exit 4; }; done
  [[ $(stat -c %a "$CAND") == 700 ]] || { echo CANDIDATE_DIR_MUST_BE_0700; exit 4; }
  # Re-check the candidate pins before switching (no drift since compose).
  grep -q "OROCONNECT_UNIFIED_CONFIG_SHA256 $(sha256sum "$CAND/runtime.json" | cut -d' ' -f1)\$" "$CAND/apache-env.conf" || { echo CANDIDATE_RUNTIME_CHANGED; exit 4; }
  grep -q "OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256 $(sha256sum "$CAND/release.json" | cut -d' ' -f1)\$" "$CAND/apache-env.conf" || { echo CANDIDATE_RELEASE_CHANGED; exit 4; }
  V=$(vhost_file); BK=$BKROOT/hybrid-activation-$(date -u +%Y%m%dT%H%M%SZ)
  install -d -m 700 "$BKROOT" "$BK"
  cp -a "$V" "$BK/vhost.conf"; echo "$V" > "$BK/vhost.path"; sha256sum "$V" > "$BK/vhost.sha256"
  [[ -e $CANARY ]] || touch "$BK/canary.absent"
  echo "$CAND" > "$BK/candidate.path"; echo "BACKUP $BK"
  trap 'echo "ACTIVATION_FAILED - restoring"; restore "$BK"; exit 5' ERR
  # Replace each UNIFIED_CONFIG pin with an Include of the candidate env; drop the other managed pins.
  awk -v inc="Include $CAND/apache-env.conf" -v keys="^[[:space:]]*SetEnv[[:space:]]+($KEYS)[[:space:]]" '
    $0 ~ "^[[:space:]]*SetEnv[[:space:]]+OROCONNECT_UNIFIED_CONFIG[[:space:]]" { match($0,/^[[:space:]]*/); print substr($0,1,RLENGTH) inc; next }
    $0 ~ keys { next } { print }' "$BK/vhost.conf" > "$V.new"
  grep -q "Include $CAND/apache-env.conf" "$V.new"
  cat "$V.new" > "$V"; rm -f "$V.new"
  if [[ -n $CANARY_IP ]]; then
    printf '<LocationMatch "^/api/index\\.php/(register|registration)(/|$)">\n  Require ip 127.0.0.1 ::1 %s\n</LocationMatch>\n' "$CANARY_IP" > "$CANARY"
    a2enconf -q oroconnect-registration-canary
    echo "CANARY registration routes restricted to $CANARY_IP"
  fi
  apache2ctl configtest
  systemctl reload apache2; sleep 2
  verify
  trap - ERR
  echo "ACTIVATED candidate=$CAND backup=$BK"
  php -r '$c=json_decode(file_get_contents($argv[1]),true);foreach(["release_scope","public_registration_authorized","real_id_processing_authorized","production_enabled","automatic_account_activation_authorized","biometric_processing_authorized"] as $k)echo "$k=".json_encode($c[$k]??null)."\n";' "$CAND/runtime.json"
  ;;
 verify) verify ;;
 open-public)
  a2disconf -q oroconnect-registration-canary; rm -f "$CANARY"; apache2ctl configtest && systemctl reload apache2
  echo REGISTRATION_ROUTES_PUBLIC ;;
 rollback)
  BK=${2:-$(ls -d $BKROOT/hybrid-activation-* 2>/dev/null | sort | tail -1)}
  [[ -n $BK && -f $BK/vhost.conf ]] || { echo NO_ACTIVATION_BACKUP; exit 6; }
  restore "$BK" ;;
 *) echo 'usage: activate.sh activate <candidate_dir> [--canary-ip IP] | verify | open-public | rollback [backup_dir]' >&2; exit 2 ;;
esac
