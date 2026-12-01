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
      max_memory_restart: '1G',
      env: { NODE_ENV: 'production' },
    },
  ],
};
