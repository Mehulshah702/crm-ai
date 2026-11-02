// pm2 start ecosystem.config.cjs  — keeps the gateway running and restarts it on crash/reboot.
module.exports = {
  apps: [{
    name: 'setucrm-wa-gateway',
    script: 'src/index.js',
    cwd: __dirname,
    instances: 1, // must stay 1: each WhatsApp login can only be held by one process
    autorestart: true,
    max_memory_restart: '700M',
    env: { NODE_ENV: 'production' },
  }],
};
