{{-- WhatsApp Web look, shared by the inbox (social/chats) and WhatsApp groups (groups/index). --}}
<style>
:root { --wa-panel: #F0F2F5; --wa-bg: #EFEAE2; --wa-in: #FFFFFF; --wa-out: #D9FDD3; --wa-ink: #111B21; --wa-sub: #667781; --wa-line: #E9EDEF; --wa-green: #00A884; --wa-hover: #F5F6F6; --wa-sel: #F0F2F5; --wa-list: #FFFFFF; }
html[data-bs-theme="dark"] { --wa-panel: #202C33; --wa-bg: #0B141A; --wa-in: #202C33; --wa-out: #005C4B; --wa-ink: #E9EDEF; --wa-sub: #8696A0; --wa-line: #222D34; --wa-green: #00A884; --wa-hover: #202C33; --wa-sel: #2A3942; --wa-list: #111B21; }
.wa { position: fixed; top: var(--app-header-height, 66px); left: calc(var(--app-sidebar-width, 80px) + 8px); right: 12px; bottom: 10px; z-index: 5;
  display: grid; grid-template-columns: minmax(300px, 400px) minmax(0, 1fr); border-radius: 12px; overflow: hidden; border: 1px solid var(--wa-line);
  background: var(--wa-list); color: var(--wa-ink); box-shadow: 0 6px 24px rgba(15, 42, 67, .08); }
@media (max-width: 1199.98px) { .wa { left: 8px; right: 8px; } }
.wa.has-info { grid-template-columns: minmax(300px, 400px) minmax(0, 1fr) 340px; }
.wa.has-rail { grid-template-columns: 72px minmax(300px, 400px) minmax(0, 1fr); }
.wa.has-rail.has-info { grid-template-columns: 72px minmax(300px, 400px) minmax(0, 1fr) 340px; }
.wa-rail { background: var(--wa-panel); border-right: 1px solid var(--wa-line); display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 10px 0; overflow-y: auto; min-height: 0; }
.wa-acc { border: 0; background: none; display: flex; flex-direction: column; align-items: center; gap: 3px; width: 64px; padding: 5px 0; border-radius: 10px; color: var(--wa-sub); }
.wa-acc:hover { background: rgba(0, 0, 0, .05); }
html[data-bs-theme="dark"] .wa-acc:hover { background: rgba(255, 255, 255, .06); }
.wa-acc small { font-size: 10.5px; line-height: 1.1; max-width: 62px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.wa-acc-av { width: 42px; height: 42px; border-radius: 50%; background: #DFE5E7; color: #54656F; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 15px; position: relative; border: 2px solid transparent; }
html[data-bs-theme="dark"] .wa-acc-av { background: #374248; color: #D1D7DB; }
.wa-acc-av.all { background: rgba(0, 168, 132, .14); color: var(--wa-green); }
.wa-acc-av.pipe { border-radius: 12px; }
.wa-acc.is-on .wa-acc-av { border-color: var(--wa-green); }
.wa-acc.is-on small { color: var(--wa-ink); font-weight: 700; }
.wa-acc.is-removed { opacity: .55; }
.wa-acc-av b { position: absolute; top: -4px; right: -6px; background: var(--wa-green); color: #fff; font-size: 10px; border-radius: 9px; min-width: 18px; height: 18px; padding: 0 4px; display: flex; align-items: center; justify-content: center; }
.wa-acc-dot { position: absolute; bottom: -1px; right: -1px; width: 11px; height: 11px; border-radius: 50%; border: 2px solid var(--wa-panel); }
.wa-acc-dot.is-on { background: #25D366; } .wa-acc-dot.is-off { background: #8696A0; }
.wa-rail-sep { width: 32px; height: 1px; background: var(--wa-line); margin: 6px 0; flex: none; }
.wa-scope { font-size: 12px; color: var(--wa-sub); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 200px; }
.wa.is-max { top: 0; left: 0; right: 0; bottom: 0; border-radius: 0; z-index: 1040; border: 0; }
/* lists */
.wa-list { display: flex; flex-direction: column; min-height: 0; border-right: 1px solid var(--wa-line); background: var(--wa-list); }
.wa-bar { height: 59px; flex: none; display: flex; align-items: center; gap: 10px; padding: 0 16px; background: var(--wa-panel); }
.wa-title { font-size: 20px; font-weight: 700; }
.wa-icon { margin-left: auto; width: 36px; height: 36px; border-radius: 50%; border: 0; background: none; color: var(--wa-sub); display: inline-flex; align-items: center; justify-content: center; font-size: 16px; }
.wa-icon:hover { background: rgba(0, 0, 0, .06); color: var(--wa-ink); }
html[data-bs-theme="dark"] .wa-icon:hover { background: rgba(255, 255, 255, .08); }
.wa-search { margin: 8px 12px 4px; height: 36px; border-radius: 8px; background: var(--wa-panel); display: flex; align-items: center; gap: 10px; padding: 0 14px; color: var(--wa-sub); }
.wa-search input { border: 0; outline: 0; background: none; flex: 1; font-size: 14px; color: var(--wa-ink); }
.wa-chips { display: flex; gap: 6px; padding: 6px 12px 8px; flex-wrap: wrap; border-bottom: 1px solid var(--wa-line); }
.wa-chips button { border: 0; border-radius: 16px; background: var(--wa-panel); color: var(--wa-sub); font-size: 13px; padding: 4px 12px; }
.wa-chips button.is-on { background: rgba(0, 168, 132, .16); color: var(--wa-green); font-weight: 700; }
.wa-items { flex: 1; overflow-y: auto; min-height: 0; }
.wa-item { display: grid; grid-template-columns: 49px minmax(0, 1fr); gap: 12px; align-items: center; width: 100%; border: 0; background: none; text-align: left; padding: 0 0 0 13px; color: var(--wa-ink); }
.wa-item:hover { background: var(--wa-hover); }
.wa-item.is-on { background: var(--wa-sel); }
.wa-item-body { border-bottom: 1px solid var(--wa-line); padding: 11px 15px 11px 0; min-width: 0; }
.wa-row { display: flex; align-items: baseline; gap: 8px; }
.wa-name { font-size: 16px; flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-time { font-size: 12px; color: var(--wa-sub); flex: none; }
.wa-item.has-unread .wa-time { color: var(--wa-green); font-weight: 700; }
.wa-prev { font-size: 14px; color: var(--wa-sub); flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-count { background: var(--wa-green); color: #fff; font-size: 12px; font-weight: 700; border-radius: 10px; min-width: 20px; height: 20px; padding: 0 6px; display: inline-flex; align-items: center; justify-content: center; flex: none; }
.wa-lead { font-size: 12px; color: var(--wa-sub); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 1px; }
.wa-lead i { color: var(--wa-green); font-style: normal; }
.wa-av { width: 49px; height: 49px; border-radius: 50%; background: #DFE5E7; color: #FFFFFF; display: flex; align-items: center; justify-content: center; font-size: 19px; font-weight: 700; position: relative; flex: none; }
html[data-bs-theme="dark"] .wa-av { background: #6B7C85; }
.wa-av img { position: absolute; inset: 0; width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
.wa-av img:not([src]), .wa-av img[data-loading] { visibility: hidden; }
.wa-av.sm { width: 40px; height: 40px; font-size: 16px; }
.wa-av .wa-ch { position: absolute; right: -2px; bottom: -2px; width: 18px; height: 18px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 10px; color: #fff; border: 2px solid var(--wa-list); }
.wa-ch.whatsapp { background: #25D366; } .wa-ch.instagram { background: #C13584; } .wa-ch.facebook { background: #0866FF; }
.wa-empty { padding: 34px 20px; text-align: center; color: var(--wa-sub); font-size: 14px; }
.wa-connect { display: block; padding: 12px 16px; font-size: 13px; text-decoration: none; border-top: 1px solid var(--wa-line); }
/* conversation */
.wa-thread { display: flex; flex-direction: column; min-width: 0; min-height: 0; background: var(--wa-bg); position: relative; }
.wa-thread::before { content: ''; position: absolute; inset: 0; opacity: .5; pointer-events: none;
  background-image: radial-gradient(rgba(0, 0, 0, .05) 1px, transparent 1.4px), radial-gradient(rgba(0, 0, 0, .035) 1px, transparent 1.4px); background-size: 22px 22px, 22px 22px; background-position: 0 0, 11px 11px; }
html[data-bs-theme="dark"] .wa-thread::before { background-image: radial-gradient(rgba(255, 255, 255, .04) 1px, transparent 1.4px), radial-gradient(rgba(255, 255, 255, .025) 1px, transparent 1.4px); }
.wa-blank { margin: auto; text-align: center; display: flex; flex-direction: column; align-items: center; gap: 10px; color: var(--wa-sub); max-width: 460px; font-size: 14px; line-height: 1.6; position: relative; }
.wa-blank b { font-size: 26px; font-weight: 300; color: var(--wa-ink); }
.wa-blank-ic { width: 84px; height: 84px; border-radius: 50%; background: rgba(0, 168, 132, .12); color: var(--wa-green); display: flex; align-items: center; justify-content: center; font-size: 42px; }
.wa-top { height: 59px; flex: none; display: flex; align-items: center; gap: 12px; padding: 0 12px 0 16px; background: var(--wa-panel); position: relative; z-index: 1; border-left: 1px solid var(--wa-line); }
.wa-top-main { min-width: 0; flex: 1; cursor: pointer; }
.wa-top-name { font-size: 16px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-top-sub { font-size: 13px; color: var(--wa-sub); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wa-top .wa-icon { margin-left: 0; }
.wa-top-btn { border: 0; background: none; color: var(--wa-sub); height: 36px; border-radius: 18px; padding: 0 10px; font-size: 13px; font-weight: 700; display: inline-flex; align-items: center; gap: 5px; text-decoration: none; }
.wa-top-btn:hover { background: rgba(0, 0, 0, .06); color: var(--wa-ink); }
.wa-top-btn.ai { color: var(--pro-ai, #6C4CF5); }
.wa-msgs { flex: 1; overflow-y: auto; min-height: 0; padding: 14px 7% 10px; display: flex; flex-direction: column; gap: 2px; position: relative; z-index: 1; }
.wa-day { align-self: center; font-size: 12.5px; color: var(--wa-sub); background: var(--wa-in); border-radius: 8px; padding: 5px 12px; margin: 10px 0; box-shadow: 0 1px .5px rgba(11, 20, 26, .13); text-transform: uppercase; }
.wa-msg { max-width: min(560px, 72%); padding: 6px 7px 8px 9px; border-radius: 8px; font-size: 14.2px; line-height: 19px; white-space: pre-wrap; word-wrap: break-word;
  background: var(--wa-in); align-self: flex-start; box-shadow: 0 1px .5px rgba(11, 20, 26, .13); position: relative; margin-top: 2px; }
.wa-msg.me { align-self: flex-end; background: var(--wa-out); }
.wa-msg.first:not(.me) { border-top-left-radius: 0; margin-top: 8px; }
.wa-msg.first.me { border-top-right-radius: 0; margin-top: 8px; }
.wa-msg .wa-who { display: block; font-size: 12.5px; font-weight: 700; color: var(--wa-green); margin-bottom: 1px; }
.wa-msg .wa-meta { float: right; margin: 6px 0 -4px 10px; font-size: 11px; color: var(--wa-sub); display: inline-flex; align-items: center; gap: 3px; }
.wa-msg img { max-width: 300px; width: 100%; border-radius: 6px; display: block; margin-bottom: 4px; }
.wa-msg a { word-break: break-all; color: #027EB5; }
html[data-bs-theme="dark"] .wa-msg a { color: #53BDEB; }
.wa-tick { font-size: 12px; letter-spacing: -3px; margin-right: 2px; }
.wa-tick.read { color: #53BDEB; }
.wa-compose { flex: none; display: flex; align-items: flex-end; gap: 8px; padding: 8px 14px; background: var(--wa-panel); position: relative; z-index: 1; }
.wa-compose .wa-icon { margin: 0 0 2px; }
.wa-compose textarea { flex: 1; resize: none; border: 0; border-radius: 8px; padding: 10px 12px; font-size: 15px; background: var(--wa-in); color: var(--wa-ink); max-height: 140px; line-height: 20px; }
.wa-compose textarea:focus { outline: 0; }
.wa-send { width: 42px; height: 42px; border-radius: 50%; border: 0; background: var(--wa-green); color: #fff; display: inline-flex; align-items: center; justify-content: center; flex: none; font-size: 17px; }
.wa-send:disabled { opacity: .6; }
.wa-file { font-size: 12px; color: var(--wa-sub); padding: 4px 18px; background: var(--wa-panel); position: relative; z-index: 1; }
.wa-note { font-size: 13px; color: var(--wa-sub); padding: 12px 18px; background: var(--wa-panel); text-align: center; position: relative; z-index: 1; }
.wa-suggest { position: relative; z-index: 1; margin: 0 14px 6px; padding: 8px 12px; border-radius: 8px; background: var(--wa-in); border-left: 3px solid var(--pro-ai, #6C4CF5); font-size: 13px; }
.wa-suggest b { color: var(--pro-ai, #6C4CF5); font-size: 12px; }
.wa-suggest .wa-sg-text { white-space: pre-wrap; margin: 2px 0 6px; }
.wa-suggest button { border: 1px solid var(--pro-ai, #6C4CF5); color: var(--pro-ai, #6C4CF5); background: none; border-radius: 6px; font-size: 12px; font-weight: 700; padding: 1px 9px; margin-right: 4px; }
/* lead info */
.wa-info { border-left: 1px solid var(--wa-line); background: var(--wa-list); overflow-y: auto; min-height: 0; }
.wa-info-top { height: 59px; display: flex; align-items: center; gap: 12px; padding: 0 12px 0 20px; background: var(--wa-panel); }
.wa-info-top b { font-size: 16px; font-weight: 400; flex: 1; }
.wa-info-hero { text-align: center; padding: 22px 18px 16px; border-bottom: 8px solid var(--wa-panel); }
.wa-info-hero .wa-av { width: 96px; height: 96px; font-size: 36px; margin: 0 auto 10px; }
.wa-info-hero h5 { font-size: 19px; margin: 0; font-weight: 400; }
.wa-info-hero div { color: var(--wa-sub); font-size: 14px; }
.wa-sec { padding: 14px 20px; border-bottom: 8px solid var(--wa-panel); font-size: 14px; }
.wa-sec h6 { font-size: 13px; color: var(--wa-sub); font-weight: 400; margin: 0 0 8px; }
.wa-kv { display: flex; justify-content: space-between; gap: 10px; padding: 3px 0; }
.wa-kv span:first-child { color: var(--wa-sub); }
.wa-kv span:last-child { text-align: right; }
.wa-stage { display: inline-block; font-size: 12px; font-weight: 700; padding: 2px 10px; border-radius: 10px; background: rgba(0, 168, 132, .14); color: var(--wa-green); }
.wa-warn { background: rgba(232, 145, 45, .12); border-radius: 8px; padding: 8px 10px; font-size: 13px; margin-top: 6px; line-height: 1.45; }
.wa-warn b { color: #B86A10; }
html[data-bs-theme="dark"] .wa-warn b { color: #F3B060; }
.wa-tags { display: flex; flex-wrap: wrap; gap: 4px; }
.wa-tags span { font-size: 11px; border: 1px solid var(--wa-line); border-radius: 4px; padding: 0 6px; }
.wa-btns { display: flex; flex-direction: column; gap: 0; padding: 4px 0 16px; }
.wa-btns a, .wa-btns button { display: flex; align-items: center; gap: 14px; padding: 12px 22px; border: 0; background: none; color: var(--wa-ink); font-size: 15px; text-align: left; text-decoration: none; }
.wa-btns a:hover, .wa-btns button:hover { background: var(--wa-hover); }
.wa-btns i, .wa-btns svg { width: 20px; color: var(--wa-sub); text-align: center; }
@media (max-width: 900px) {
  .wa, .wa.has-info, .wa.has-rail, .wa.has-rail.has-info { grid-template-columns: 1fr; }
  .wa-rail { flex-direction: row; overflow-x: auto; padding: 6px; } .wa.has-thread .wa-rail { display: none; }
  .wa.has-thread .wa-list { display: none; } .wa:not(.has-thread) .wa-thread { display: none; }
  .wa .wa-info:not([hidden]) { position: absolute; inset: 0; z-index: 3; }
}
.wa-switch { display: inline-flex; background: var(--wa-list); border: 1px solid var(--wa-line); border-radius: 18px; padding: 2px; gap: 2px; flex: none; }
.wa-switch a { font-size: 14px; font-weight: 700; color: var(--wa-sub); text-decoration: none; padding: 5px 14px; border-radius: 16px; line-height: 1.2; }
.wa-switch a:hover { color: var(--wa-ink); }
.wa-switch a.is-on { background: rgba(0, 168, 132, .16); color: var(--wa-green); }
.wa-switch a:focus-visible { outline: 2px solid var(--wa-green); outline-offset: 1px; }
</style>
