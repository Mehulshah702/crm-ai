<style>
/* WhatsApp Lite studio (templates, Salesbot, broadcasts). Theme variables only: works in light/dark and every UI style. */
.wls { max-width: 1180px; padding: 16px 0 40px; font-size: 13px; }
.wls-head { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 14px; }
.wls-head h4 { margin: 0; font-size: 20px; font-weight: 700; }
.wls-head p { margin: 2px 0 0; color: var(--bs-secondary-color); font-size: 13px; }
.wls-tabs { display: flex; flex-wrap: wrap; gap: 2px; border-bottom: 1px solid var(--bs-border-color); margin-bottom: 18px; }
.wls-tabs a { padding: 8px 14px; color: var(--bs-secondary-color); text-decoration: none; border-bottom: 2px solid transparent; margin-bottom: -1px; font-size: 13px; display: inline-flex; gap: 6px; align-items: center; }
.wls-tabs a:hover { color: var(--bs-body-color); }
.wls-tabs a.is-on { color: var(--bs-primary); border-bottom-color: var(--bs-primary); font-weight: 700; }
.wls-card { background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: 8px; }
.wls-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 12px; }
.wls-tpl { padding: 14px; display: flex; flex-direction: column; gap: 8px; min-height: 170px; cursor: pointer; text-align: left; color: var(--bs-body-color); }
.wls-tpl:hover { border-color: var(--bs-primary); }
.wls-tpl h6 { margin: 0; font-size: 14px; font-weight: 700; }
.wls-tpl .wls-body { white-space: pre-wrap; color: var(--bs-secondary-color); font-size: 12px; line-height: 1.5; display: -webkit-box; -webkit-line-clamp: 5; -webkit-box-orient: vertical; overflow: hidden; flex: 1; }
.wls-meta { display: flex; gap: 8px; align-items: center; font-size: 11px; color: var(--bs-secondary-color); }
.wls-pill { display: inline-block; padding: 1px 8px; border-radius: 4px; background: rgba(var(--bs-primary-rgb), .1); color: var(--bs-primary); font-size: 11px; font-weight: 700; }
.wls-pill.is-green { background: rgba(37, 211, 102, .14); color: #138a43; }
.wls-pill.is-grey { background: var(--bs-tertiary-bg); color: var(--bs-secondary-color); }
.wls-pill.is-red { background: rgba(var(--bs-danger-rgb), .12); color: var(--bs-danger); }
.wls-pill.is-amber { background: rgba(var(--bs-warning-rgb), .18); color: #8a6100; }
.wls-empty { padding: 40px 20px; text-align: center; color: var(--bs-secondary-color); }
.wls-empty b { display: block; color: var(--bs-body-color); font-size: 15px; margin-bottom: 4px; }
/* phone preview */
.wls-phone { background: #E8DFD6; border-radius: 10px; padding: 16px 12px; min-height: 220px; }
html[data-bs-theme="dark"] .wls-phone { background: #0B141A; }
.wls-bubble { background: #D9FDD3; color: #111B21; border-radius: 8px 0 8px 8px; padding: 7px 9px 18px; max-width: 92%; margin-left: auto; white-space: pre-wrap; word-wrap: break-word; font-size: 13px; line-height: 1.45; position: relative; box-shadow: 0 1px .5px rgba(0,0,0,.13); }
html[data-bs-theme="dark"] .wls-bubble { background: #005C4B; color: #E9EDEF; }
.wls-bubble:after { content: attr(data-time); position: absolute; right: 8px; bottom: 3px; font-size: 10px; opacity: .6; }
.wls-attach { display: flex; align-items: center; gap: 6px; background: rgba(0,0,0,.06); border-radius: 6px; padding: 6px 8px; margin-bottom: 6px; font-size: 12px; }
.wls-toolbar { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 6px; align-items: center; }
.wls-toolbar .btn { font-size: 12px; padding: 2px 8px; }
/* tables */
.wls-table { width: 100%; font-size: 13px; }
.wls-table th { font-size: 12px; color: var(--bs-secondary-color); font-weight: 700; padding: 8px 12px; border-bottom: 1px solid var(--bs-border-color); text-align: left; }
.wls-table td { padding: 10px 12px; border-bottom: 1px solid var(--bs-border-color); vertical-align: middle; }
.wls-table tr:last-child td { border-bottom: 0; }
.wls-progress { height: 6px; background: var(--bs-tertiary-bg); border-radius: 3px; overflow: hidden; min-width: 120px; }
.wls-progress > i { display: block; height: 100%; background: var(--bs-primary); }
.wls-warn { border: 1px solid rgba(var(--bs-warning-rgb), .5); background: rgba(var(--bs-warning-rgb), .08); border-radius: 8px; padding: 10px 14px; font-size: 12px; line-height: 1.55; }
.wls-switch { position: relative; width: 36px; height: 20px; border-radius: 10px; background: var(--bs-secondary-bg); border: 0; padding: 0; }
.wls-switch:after { content: ''; position: absolute; left: 2px; top: 2px; width: 16px; height: 16px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.3); transition: left .15s; }
.wls-switch.is-on { background: #25D366; }
.wls-switch.is-on:after { left: 18px; }
@media (prefers-reduced-motion: reduce) { .wls-switch:after { transition: none; } }
</style>
