#!/usr/bin/env bash
# Set the Raspberry Pi fan speed. 0 returns it to automatic control.
# Usage: pi_fan.sh 0-100|auto|full|hold
set -euo pipefail

action="${1:-}"
sys_root="${YARBO_PI_SYS:-}"
run_dir="${YARBO_PI_RUN:-/run}"
mode_file="${run_dir}/yarbo-pi-fan-mode"
pid_file="${run_dir}/yarbo-pi-fan-hold.pid"
note_file="${run_dir}/yarbo-pi-fan-note"
hold_unit="yarbo-pi-fan-hold"
too_slow_note="Fan returned to auto because that speed is too slow to keep the Pi cool."

sys_path() {
  printf '%s%s' "$sys_root" "$1"
}

speed=""
if [[ "$action" == "hold" ]]; then
  speed="hold"
elif [[ "$action" == "auto" || "$action" == "0" ]]; then
  speed="0"
elif [[ "$action" == "full" ]]; then
  speed="100"
elif [[ "$action" =~ ^[0-9]+$ ]] && (( action >= 1 && action <= 100 )); then
  speed="$action"
else
  echo "Fan speed must be from 0 to 100." >&2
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

percent_to_pwm() {
  echo $(( ($1 * 255 + 50) / 100 ))
}

pi_temp_mc() {
  local zone type raw fallback=""
  for zone in "$(sys_path /sys/class/thermal)"/thermal_zone*; do
    [[ -r "$zone/temp" ]] || continue
    raw="$(tr -d '[:space:]' < "$zone/temp")"
    [[ "$raw" =~ ^[0-9]+$ ]] || continue
    type="$(tr '[:upper:]' '[:lower:]' < "$zone/type" 2>/dev/null || true)"
    if [[ "$type" == *cpu* || "$type" == *soc* ]]; then
      printf '%s\n' "$raw"
      return 0
    fi
    if [[ -z "$fallback" ]]; then
      fallback="$raw"
    fi
  done
  if [[ -n "$fallback" ]]; then
    printf '%s\n' "$fallback"
  fi
}

# Automatic control steps the fan up as the Pi warms. A manual speed below
# that step is too slow to keep the board cool.
auto_pwm_for_temp() {
  local temp="$1"
  if (( temp >= 75000 )); then
    echo 250
  elif (( temp >= 67500 )); then
    echo 175
  elif (( temp >= 60000 )); then
    echo 125
  elif (( temp >= 50000 )); then
    echo 75
  else
    echo 0
  fi
}

speed_too_slow() {
  local percent="$1"
  local temp want have
  temp="$(pi_temp_mc || true)"
  [[ "$temp" =~ ^[0-9]+$ ]] || return 1
  if (( temp >= 80000 )); then
    return 0
  fi
  want="$(auto_pwm_for_temp "$temp")"
  have="$(percent_to_pwm "$percent")"
  (( have < want ))
}

clear_note() {
  rm -f "$note_file"
}

return_to_auto() {
  printf 'auto\n' > "$mode_file"
  restore_auto || true
  printf '%s\n' "$too_slow_note" > "$note_file"
}

saved_speed() {
  local raw
  raw="$(tr -d '[:space:]' < "$mode_file" 2>/dev/null || true)"
  if [[ "$raw" == "full" ]]; then
    printf '100\n'
    return 0
  fi
  if [[ "$raw" =~ ^[0-9]+$ ]] && (( raw >= 1 && raw <= 100 )); then
    printf '%s\n' "$raw"
    return 0
  fi
  return 1
}

hold_pids() {
  local pid cmd
  for pid in /proc/[0-9]*; do
    pid="${pid#/proc/}"
    [[ "$pid" == "$$" ]] && continue
    # A process can exit between listing /proc and opening its command line.
    # Redirecting inside the braces keeps that race off the settings page.
    cmd="$({ tr '\0' ' ' < "/proc/$pid/cmdline"; } 2>/dev/null || true)"
    if [[ "$cmd" == *"pi_fan.sh hold"* ]]; then
      printf '%s\n' "$pid"
    fi
  done
}

holder_running() {
  local pids
  pids="$(hold_pids || true)"
  [[ -n "$pids" ]]
}

run_bounded() {
  if command -v timeout >/dev/null 2>&1; then
    timeout 2 "$@" >/dev/null 2>&1 || true
  else
    "$@" >/dev/null 2>&1 || true
  fi
}

stop_holder() {
  local pid tries
  if [[ -z "$sys_root" ]] && command -v systemctl >/dev/null 2>&1; then
    run_bounded systemctl stop "${hold_unit}.service"
    run_bounded systemctl reset-failed "${hold_unit}.service"
  fi
  if [[ -f "$pid_file" ]]; then
    pid="$(cat "$pid_file" 2>/dev/null || true)"
    if [[ "$pid" =~ ^[0-9]+$ ]]; then
      kill "$pid" 2>/dev/null || true
    fi
    rm -f "$pid_file"
  fi
  for pid in $(hold_pids); do
    kill "$pid" 2>/dev/null || true
  done
  tries=0
  while holder_running && [[ "$tries" -lt 20 ]]; do
    sleep 0.1
    tries=$((tries + 1))
  done
  for pid in $(hold_pids); do
    kill -9 "$pid" 2>/dev/null || true
  done
}

force_speed() {
  local percent="$1"
  local want
  # Do not write a manual speed after the slider has gone back to auto.
  if [[ "$action" == "hold" ]] && ! saved_speed >/dev/null; then
    return 0
  fi
  # Manual PWM is what keeps a chosen speed. Writing the cooling state hands
  # the fan back to the temperature governor, which changes the speed.
  if [[ -n "$enable" ]]; then
    write_sys "$enable" 1
  fi
  if [[ "$action" == "hold" ]] && ! saved_speed >/dev/null; then
    return 0
  fi
  want="$(percent_to_pwm "$percent")"
  if [[ -n "$pwm" ]]; then
    write_sys "$pwm" "$want"
  elif [[ -n "$cooling" && -r "$cooling_max" ]]; then
    write_sys "$cooling" "$(read_sys "$cooling_max")"
  fi
}

restore_auto() {
  if [[ -n "$enable" ]]; then
    write_sys "$enable" 2
  fi
}

fan_is_speed() {
  local percent="$1"
  local pwm_now enable_now want cooling_now max_now
  want="$(percent_to_pwm "$percent")"
  if [[ -n "$pwm" ]]; then
    pwm_now="$(read_sys "$pwm")"
    [[ "$pwm_now" == "$want" ]] || return 1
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

fan_is_auto() {
  local enable_now
  if holder_running; then
    return 1
  fi
  if [[ -n "$enable" ]]; then
    enable_now="$(read_sys "$enable")"
    [[ "$enable_now" == "2" ]] || return 1
  fi
  return 0
}

hold_speed() {
  local percent
  trap 'exit 0' TERM INT
  while percent="$(saved_speed)"; do
    if speed_too_slow "$percent"; then
      return_to_auto
      exit 0
    fi
    force_speed "$percent" || true
    saved_speed >/dev/null || break
    sleep 1 &
    wait $! || true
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

if [[ "$speed" == "hold" ]]; then
  hold_speed
  exit 0
fi

if [[ "$speed" == "0" ]]; then
  printf 'auto\n' > "$mode_file"
  stop_holder
  # Set automatic control only after the holder has stopped, otherwise the
  # holder can switch the fan back to a manual speed as it exits.
  restore_auto
  clear_note
  if ! fan_is_auto; then
    echo "The fan did not return to auto." >&2
    exit 1
  fi
  echo "Fan is back on auto."
  exit 0
fi

if speed_too_slow "$speed"; then
  stop_holder
  return_to_auto
  echo "$too_slow_note"
  exit 0
fi

clear_note
printf '%s\n' "$speed" > "$mode_file"
if ! force_speed "$speed"; then
  printf 'auto\n' > "$mode_file"
  echo "Could not write the fan control." >&2
  exit 1
fi
start_holder

if ! fan_is_speed "$speed"; then
  printf 'auto\n' > "$mode_file"
  stop_holder
  restore_auto || true
  echo "The fan did not stay at that speed." >&2
  exit 1
fi

echo "Fan speed is ${speed}%."
