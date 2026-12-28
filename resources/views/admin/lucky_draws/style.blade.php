<style>
.la{--a:#6d28d9;--pink:#db2777;--ink:#1b1730;--muted:#6f6b85;--line:#ebe8f4;color:var(--ink);font-size:14px;max-width:1280px;margin:0 auto;padding-bottom:32px}
.la *{box-sizing:border-box}
.la-hero{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:16px;margin-bottom:20px;padding:24px 28px;border-radius:20px;color:#fff;background:linear-gradient(120deg,#2a1458,#6d28d9 60%,#db2777)}
.la-hero h2{margin:0 0 6px;font-size:28px;font-weight:800;color:#fff;overflow-wrap:anywhere}
.la-hero p{margin:0;opacity:.85}
.la-row{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0}
.la form{margin:0}
.la-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:38px;padding:7px 16px;border:1px solid var(--line);border-radius:10px;background:#fff;color:#3d3a52;font-weight:700;cursor:pointer;text-decoration:none!important;transition:transform .15s,box-shadow .15s}
.la-btn:hover{transform:translateY(-1px);box-shadow:0 6px 14px rgba(40,20,90,.14);color:#3d3a52}
.la-btn:focus-visible,.la-tab:focus-visible{outline:3px solid #f59e0b;outline-offset:2px}
.la-primary,.la-primary:hover{background:var(--a);border-color:var(--a);color:#fff}
.la-green,.la-green:hover{background:#ecfbf4;border-color:#b7ead1;color:#047857}
.la-red,.la-red:hover{background:#fef1f0;border-color:#f6cfcb;color:#b42318}
.la-sm{min-height:32px;padding:4px 11px;font-size:12px}
.la-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px;margin-bottom:20px}
.la-card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 4px 18px rgba(40,20,90,.05)}
.la-stat{color:var(--muted);font-weight:650;border-left:5px solid var(--a)}
.la-stat b{display:block;font-size:30px;line-height:1.2;color:var(--ink)}
.la-stat.green{border-left-color:#10b981}.la-stat.amber{border-left-color:#f59e0b}.la-stat.red{border-left-color:#ef4444}
.la-tools{display:flex;flex-wrap:wrap;justify-content:space-between;gap:12px;margin-bottom:20px}
.la-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px}
.la-tab{padding:9px 18px;border-radius:999px;border:1px solid var(--line);background:#fff;color:var(--muted);font-weight:700;text-decoration:none!important}
.la-tab.on{background:var(--ink);border-color:var(--ink);color:#fff}
.la-table{overflow-x:auto;padding:0}
.la table{width:100%;border-collapse:collapse;text-align:left}
.la th{padding:13px 16px;background:#f8f7fc;color:var(--muted);font-size:12px;text-transform:uppercase;letter-spacing:.04em;white-space:nowrap}
.la td{padding:14px 16px;border-top:1px solid var(--line);vertical-align:middle}
.la tbody tr:hover td{background:#fbfaff}
.la tbody tr.win td{background:#fff7e0}
.la-actions{display:flex;gap:6px;flex-wrap:nowrap}
.la-pill{display:inline-block;padding:4px 11px;border-radius:999px;font-weight:750;font-size:12px;background:#eef0f4;color:#475467;white-space:nowrap}
.la-pill.live,.la-pill.accepted{background:#e3f8ee;color:#047857}.la-pill.upcoming{background:#f1ebfe;color:var(--a)}
.la-pill.pending,.la-pill.winner{background:#fff0cc;color:#8a5200}.la-pill.rejected{background:#fdeceb;color:#b42318}
.la-hero .la-pill{margin-right:8px}
.la-thumb,.la-avatar{width:48px;height:48px;border-radius:12px;object-fit:cover}
.la-avatar{display:inline-flex;align-items:center;justify-content:center;background:#f1ebfe;color:var(--a);font-weight:800;font-size:18px}
.la-empty{text-align:center;padding:40px 16px!important;color:var(--muted)}
/* winners */
.la-winners{position:relative;overflow:hidden;margin-bottom:20px;padding:30px 20px;border-radius:22px;text-align:center;color:#fff;background:radial-gradient(circle at 50% 0,#6b3fc4,#1d0f3f 70%)}
.la-winners::before{content:"";position:absolute;inset:0;pointer-events:none;opacity:.5;background-image:radial-gradient(#fbbf24 2px,transparent 3px),radial-gradient(#f472b6 2px,transparent 3px),radial-gradient(#67e8f9 2px,transparent 3px);background-size:90px 90px,130px 130px,110px 110px;background-position:0 0,40px 60px,70px 20px}
.la-winners>*{position:relative}
.la-winners h3{margin:0 0 20px;font-size:26px;font-weight:850;color:#fcd34d}
.la-podium{display:flex;flex-wrap:wrap;justify-content:center;gap:18px}
.la-winner{width:220px;padding:22px 16px;border-radius:18px;background:#fff;color:var(--ink);border:3px solid #fbbf24;box-shadow:0 0 30px rgba(251,191,36,.45);animation:la-pop .5s ease both}
.la-winner .crown{font-size:32px;line-height:1}
.la-winner .la-thumb,.la-winner .la-avatar{width:96px;height:96px;margin:8px auto 10px;border-radius:50%;border:4px solid #fde68a;display:flex;font-size:34px}
.la-winner strong{display:block;font-size:17px;overflow-wrap:anywhere}
.la-winner span{color:var(--muted)}
@keyframes la-pop{from{opacity:0;transform:scale(.8)}}
@media(prefers-reduced-motion:reduce){.la-winner{animation:none}}
/* form */
.la input:not([type=checkbox]),.la select,.la textarea{border:1px solid #d9d5e8;border-radius:10px;padding:10px 12px;background:#fff}
.la input:focus,.la select:focus,.la textarea:focus{outline:3px solid #ddd0fb;border-color:var(--a)}
.la-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:18px;max-width:820px;margin:0 auto!important;padding:28px}
.la-form label{font-weight:700;margin:0}
.la-form label>:not([type=checkbox]){display:block;width:100%;margin-top:7px}
.la-form .wide{grid-column:1/-1}
.la-error{color:#b42318;background:#fef1f0;padding:10px 14px;border-radius:10px}
.la-ok{color:#047857;background:#ecfbf4;padding:10px 14px;border-radius:10px}
</style>