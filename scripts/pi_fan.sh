#!/usr/bin/env bash
# Force the Raspberry Pi fan to full speed, or put it back on automatic control.
# Usage: pi_fan.sh full|auto
set -euo pipefail

action="${1:-}"
sys_root="${YARBO_PI_SYS:-}"
run_dir="${YARBO_PI_RUN:-/run}"
mode_file="${run_dir}/yarbo-pi-fan-mode"
pid_file="${run_dir}/yarbo-pi-fan-hold.pid"

sys_path() {
  printf '%s%s' "$sys_root" "$1"
}

if [[ "$action" != "full" && "$action" != "auto" ]]; then
  echo "Fan mode must be full or auto." >&2
  exit 2
fi

pwm=""
enable=""
cooling=""
cooling_max=""

shopt -s nullglob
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
  if [[ "$name" != *fan* && "$name" != *pwmfan* && "$has_rpm" -eq 0 ]]; then
    continue
  fi
  if [[ "$has_pwm" -eq 1 ]]; then
    pwm="$hwmon/pwm1"
  fi
  if [[ -f "$hwmon/pwm1_enable" ]]; then
    enable="$hwmon/pwm1_enable"
  fi
  break
done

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
    exit 1
  fi
}

stop_holder() {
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
  if [[ -n "$enable" ]]; then
    write_sys "$enable" 1
  fi
  if [[ -n "$pwm" ]]; then
    write_sys "$pwm" 255
  fi
  if [[ -n "$cooling" && -r "$cooling_max" ]]; then
    write_sys "$cooling" "$(tr -d '[:space:]' < "$cooling_max")"
  fi
}

mkdir -p "$run_dir"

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
force_full

# Manual PWM stays at full speed. If the kernel has no manual mode, keep
# reasserting full speed until Fan auto is pressed.
if [[ -z "$enable" ]]; then
  stop_holder
  (
    while [[ "$(cat "$mode_file" 2>/dev/null || true)" == "full" ]]; do
      if [[ -n "$pwm" ]]; then
        printf '255\n' > "$pwm" || true
      fi
      if [[ -n "$cooling" && -r "$cooling_max" ]]; then
        printf '%s\n' "$(tr -d '[:space:]' < "$cooling_max")" > "$cooling" || true
      fi
      sleep 2
    done
  ) >/dev/null 2>&1 &
  echo $! > "$pid_file"
fi

echo "Fan is forced to full speed."
