#!/usr/bin/env bash
# Force the Raspberry Pi fan to full speed, or put it back on automatic control.
# Usage: pi_fan.sh full|auto|hold
set -euo pipefail

action="${1:-}"
sys_root="${YARBO_PI_SYS:-}"
run_dir="${YARBO_PI_RUN:-/run}"
mode_file="${run_dir}/yarbo-pi-fan-mode"
pid_file="${run_dir}/yarbo-pi-fan-hold.pid"
hold_unit="yarbo-pi-fan-hold"

sys_path() {
  printf '%s%s' "$sys_root" "$1"
}

if [[ "$action" != "full" && "$action" != "auto" && "$action" != "hold" ]]; then
  echo "Fan mode must be full or auto." >&2
  exit 2
fi

pwm=""
enable=""
cooling=""
cooling_max=""

shopt -s nullglob
pick_hwmon() {
  local prefer_pwmfan="$1"
  local hwmon name has_pwm has_rpm
  for hwmon in "$(sys_path /sys/class/hwmon)"/hwmon*; do
    [[ -d "$hwmon" ]] || continue
    name="$(tr '[:upper:]' '[:lower:]' < "$hwmon/name" 2>/dev/null || true)"
    has_pwm=0
    has_rpm=0
    [[ -f "$hwmon/pwm1" ]] && has_pwm=1
    [[ -f "$hwmon/fan1_input" ]] && has_rpm=1
    if [[ "$has_pwm" -eq 0 && "$has_rpm" -eq 0 ]]; then
      continue
    fi
    if [[ "$prefer_pwmfan" -eq 1 && "$name" != *pwmfan* ]]; then
      continue
    fi
    if [[ "$prefer_pwmfan" -eq 0 && "$name" != *fan* && "$name" != *pwmfan* && "$has_rpm" -eq 0 ]]; then
      continue
    fi
    if [[ "$has_pwm" -eq 1 ]]; then
      pwm="$hwmon/pwm1"
    fi
    if [[ -f "$hwmon/pwm1_enable" ]]; then
      enable="$hwmon/pwm1_enable"
    fi
    return 0
  done
  return 1
}

pick_hwmon 1 || pick_hwmon 0 || true

for device in "$(sys_path /sys/class/thermal)"/cooling_device*; do
  [[ -d "$device" ]] || continue
  type="$(tr '[:upper:]' '[:lower:]' < "$device/type" 2>/dev/null || true)"
  if [[ "$type" == *fan* ]]; then
    cooling="$device/cur_state"
    cooling_max="$device/max_state"
    break
  fi
done

if [[ -z "$pwm" && -z "$cooling" ]]; then
  echo "No fan is fitted on this Pi." >&2
  exit 1
fi

write_sys() {
  local path="$1"
  local value="$2"
  if [[ ! -e "$path" ]]; then
    return 0
  fi
  if ! printf '%s\n' "$value" > "$path"; then
    echo "Could not write the fan control." >&2
    return 1
  fi
}

read_sys() {
  local path="$1"
  if [[ -z "$path" || ! -r "$path" ]]; then
    return 0
  fi
  tr -d '[:space:]' < "$path"
}

stop_holder() {
  if [[ -z "$sys_root" ]] && command -v systemctl >/dev/null 2>&1; then
    systemctl stop "${hold_unit}.service" >/dev/null 2>&1 || true
    systemctl reset-failed "${hold_unit}.service" >/dev/null 2>&1 || true
  fi
  if [[ -f "$pid_file" ]]; then
    local pid
    pid="$(cat "$pid_file" 2>/dev/null || true)"
    if [[ "$pid" =~ ^[0-9]+$ ]]; then
      kill "$pid" 2>/dev/null || true
    fi
    rm -f "$pid_file"
  fi
}

force_full() {
  # Manual PWM is what keeps a Pi fan at full speed. Writing the cooling
  # state hands the fan back to the temperature governor, which drops it.
  if [[ -n "$enable" ]]; then
    write_sys "$enable" 1
  fi
  if [[ -n "$pwm" ]]; then
    write_sys "$pwm" 255
  elif [[ -n "$cooling" && -r "$cooling_max" ]]; then
    write_sys "$cooling" "$(read_sys "$cooling_max")"
  fi
}

fan_is_full() {
  local pwm_now enable_now cooling_now max_now
  if [[ -n "$pwm" ]]; then
    pwm_now="$(read_sys "$pwm")"
    [[ "$pwm_now" == "255" ]] || return 1
    if [[ -n "$enable" ]]; then
      enable_now="$(read_sys "$enable")"
      [[ "$enable_now" == "1" ]] || return 1
    fi
    return 0
  fi
  if [[ -n "$cooling" && -r "$cooling_max" ]]; then
    cooling_now="$(read_sys "$cooling")"
    max_now="$(read_sys "$cooling_max")"
    [[ -n "$cooling_now" && "$cooling_now" == "$max_now" ]]
    return
  fi
  return 1
}

hold_full() {
  while [[ "$(tr -d '[:space:]' < "$mode_file" 2>/dev/null || true)" == "full" ]]; do
    force_full || true
    sleep 1
  done
}

start_holder() {
  stop_holder
  local script
  script="$(readlink -f "$0" 2>/dev/null || printf '%s' "$0")"
  # A holder started from the panel request must leave that service, or the
  # fan drops back as soon as the website request ends.
  if [[ -z "$sys_root" && "$(id -u)" -eq 0 ]] && command -v systemd-run >/dev/null 2>&1; then
    if systemd-run --unit="$hold_unit" --collect --quiet /bin/bash "$script" hold; then
      return 0
    fi
  fi
  /bin/bash "$script" hold </dev/null >/dev/null 2>&1 &
  echo $! > "$pid_file"
}

mkdir -p "$run_dir"

if [[ "$action" == "hold" ]]; then
  hold_full
  exit 0
fi

if [[ "$action" == "auto" ]]; then
  printf 'auto\n' > "$mode_file"
  stop_holder
  if [[ -n "$enable" ]]; then
    write_sys "$enable" 2
  fi
  echo "Fan is back on auto."
  exit 0
fi

printf 'full\n' > "$mode_file"
if ! force_full; then
  printf 'auto\n' > "$mode_file"
  echo "Could not write the fan control." >&2
  exit 1
fi
start_holder

if ! fan_is_full; then
  printf 'auto\n' > "$mode_file"
  stop_holder
  if [[ -n "$enable" ]]; then
    write_sys "$enable" 2 || true
  fi
  echo "The fan did not stay at full speed." >&2
  exit 1
fi

echo "Fan is forced to full speed."
