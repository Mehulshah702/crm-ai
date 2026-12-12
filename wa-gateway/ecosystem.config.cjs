// pm2 start ecosystem.config.cjs && pm2 save && pm2 startup
// Keeps the gateway running and restarts it on crash/reboot. Logins are kept across restarts.
module.exports = {
  apps: [
    {
      name: 'setucrm-wa-gateway',
      script: 'src/index.js',
      cwd: __dirname,
      instances: 1, // MUST stay 1: each WhatsApp login can only be held by one process
      exec_mode: 'fork',
      autorestart: true,
      restart_delay: 3000,
      exp_backoff_restart_delay: 2000,
      kill_timeout: 12000, // let it save logins before stopping
      // Last resort only: the gateway restarts itself cleanly at MAX_RSS_MB (2048) first, and frees memory at
      // MEM_CLEAN_MB (1200) before that. pm2 must stay above MAX_RSS_MB or it kills the process mid-save.
      max_memory_restart: '2200M',
      // --expose-gc: lets the Clean level (src/memory.js) run a full garbage collection after flushing caches.
      node_args: '--expose-gc',
      // MALLOC_ARENA_MAX=2: fewer glibc malloc arenas, so freed memory goes back to the server instead of staying
      // reserved by the process. Needs `pm2 restart ecosystem.config.cjs --update-env` to take effect.
      env: { NODE_ENV: 'production', MALLOC_ARENA_MAX: '2' },
    },
  ],
};
