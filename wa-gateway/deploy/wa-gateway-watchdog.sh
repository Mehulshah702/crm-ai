#!/usr/bin/env bash
# Watchdog for servers WITHOUT root, pm2 or systemd (like the current SetuCRM server).
# Crontab (every minute):
#   * * * * * /home/USER/wa-gateway-watchdog.sh >> /home/USER/logs/wa-gateway-watchdog.log 2>&1
#
# Starts the gateway if it is not running, and restarts it if /health stops answering.
# Only ever starts ONE copy (the gateway also refuses to start twice with the same DATA_DIR).

APP_DIR="${APP_DIR:-/path/to/setucrm/wa-gateway}"   # <-- edit
NODE_BIN="${NODE_BIN:-$HOME/node/bin/node}"          # <-- edit (which node)
LOG_FILE="${LOG_FILE:-$HOME/logs/wa-gateway.log}"
PORT="$(grep -E '^PORT=' "$APP_DIR/.env" 2>/dev/null | cut -d= -f2)"; PORT="${PORT:-3100}"
PID_FILE="$APP_DIR/.gateway.pid"

mkdir -p "$(dirname "$LOG_FILE")"
running_pid() {
  [ -f "$PID_FILE" ] || return 1
  local pid; pid="$(cat "$PID_FILE")"
  kill -0 "$pid" 2>/dev/null && echo "$pid"
}

start() {
  cd "$APP_DIR" || exit 1
  nohup "$NODE_BIN" src/index.js >> "$LOG_FILE" 2>&1 &
  echo $! > "$PID_FILE"
  echo "$(date -Is) started gateway pid $!"
}

PID="$(running_pid)"
if [ -z "$PID" ]; then
  start
  exit 0
fi

# Running: check that it answers. 3 tries, 10 s apart, before restarting.
for i in 1 2 3; do
  if curl -fsS --max-time 10 "http://127.0.0.1:$PORT/health" > /dev/null; then exit 0; fi
  sleep 10
done
echo "$(date -Is) gateway pid $PID not answering /health, restarting"
kill -TERM "$PID"; sleep 12; kill -9 "$PID" 2>/dev/null
start
