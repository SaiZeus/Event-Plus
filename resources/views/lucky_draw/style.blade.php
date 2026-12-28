<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;800&family=Noto+Sans+Myanmar:wght@400;700;800&display=swap">
<style>
.ld{--ink:#1b1730;--muted:#6f6b85;--pink:#db2777;--violet:#6d28d9;--line:#ebe8f4;background:#faf8ff;color:var(--ink);line-height:1.7}
.ld h1,.ld h2,.ld h3{font-family:'Bricolage Grotesque','Noto Sans Myanmar',system-ui,sans-serif;font-weight:800;color:inherit;line-height:1.5}
.ld-hero{position:relative;overflow:hidden;padding:3rem 0 5rem;text-align:center;color:#fff;background:radial-gradient(circle at 50% 0,#6b3fc4,#1d0f3f 72%)}
.ld-hero::before{content:"";position:absolute;inset:0;pointer-events:none;opacity:.45;background-image:radial-gradient(#fbbf24 2px,transparent 3px),radial-gradient(#f472b6 2px,transparent 3px),radial-gradient(#67e8f9 2px,transparent 3px);background-size:90px 90px,130px 130px,110px 110px;background-position:0 0,40px 60px,70px 20px}
.ld-hero .container{position:relative}
.ld-gift{font-size:3.2rem;line-height:1.2}
.ld-hero h1{font-size:clamp(2rem,6vw,3.4rem);margin:.25rem 0 .5rem;overflow-wrap:anywhere}
.ld-hero p{margin:0;color:rgba(255,255,255,.85)}
.ld-back{display:inline-block;margin-bottom:1rem;padding:.35rem 1rem;border:1px solid rgba(255,255,255,.35);border-radius:999px;color:#fff!important;text-decoration:none!important}
.ld-body{padding-top:2.5rem;padding-bottom:3rem}
.ld-body h2{font-size:1.5rem;margin:0 0 1rem}
.ld-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,300px),1fr));gap:1.4rem;margin-bottom:2.5rem}
.ld-ticket{display:flex;flex-direction:column;background:#fff;border-radius:20px;text-decoration:none!important;color:var(--ink)!important;filter:drop-shadow(0 8px 18px rgba(40,20,90,.12));transition:transform .2s}
.ld-ticket:hover{transform:translateY(-5px)}
.ld-ticket:focus-visible,.ld-back:focus-visible,.ld-btn:focus-visible{outline:3px solid #f59e0b;outline-offset:3px}
.ld-ticket__top{flex:1;min-height:9rem;padding:1.4rem;border-radius:20px 20px 0 0;color:#fff;background:linear-gradient(135deg,#57536b,#8a86a0)}
.ld-ticket--live .ld-ticket__top{background:linear-gradient(135deg,#6d28d9,#db2777)}
.ld-ticket--upcoming .ld-ticket__top{background:linear-gradient(135deg,#312e81,#6d28d9)}
.ld-ticket__icon{display:block;font-size:2rem}
.ld-ticket h3{font-size:1.3rem;margin:.5rem 0 0;overflow-wrap:anywhere}
.ld-ticket__stub{position:relative;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.75rem;padding:1.1rem 1.4rem;border-top:2px dashed var(--line);color:var(--muted)}
.ld-ticket__stub::before,.ld-ticket__stub::after{content:"";position:absolute;top:-11px;width:20px;height:20px;border-radius:50%;background:#faf8ff}
.ld-ticket__stub::before{left:-10px}.ld-ticket__stub::after{right:-10px}
.ld-ticket__stub strong{padding:.3rem 1.2rem;border-radius:999px;background:#f1ebfe;color:var(--violet)}
.ld-ticket--live .ld-ticket__stub strong{background:var(--pink);color:#fff}
.ld-panel{position:relative;max-width:640px;margin:-5rem auto 0;padding:clamp(1.25rem,4vw,2.25rem);background:#fff;border:1px solid var(--line);border-top:6px solid #fbbf24;border-radius:22px;box-shadow:0 22px 50px rgba(40,20,90,.14)}
.ld-panel label{display:block;font-weight:700;margin-bottom:1.1rem}
.ld-panel input{display:block;width:100%;margin-top:.35rem;padding:.8rem .95rem;border:1px solid #d9d5e8;border-radius:12px;background:#fcfbff}
.ld-panel input:focus{outline:3px solid #ddd0fb;border-color:var(--violet)}
.ld-panel input[type=file]{border:2px dashed #cbbdf0}
.ld-state{text-align:center;padding:1.5rem 0}
.ld-state span{display:block;font-size:3rem}
.ld-btn{width:100%;padding:.95rem;border:0;border-radius:999px;background:linear-gradient(90deg,#6d28d9,#db2777);color:#fff;font-weight:800;font-size:1.05rem;cursor:pointer;box-shadow:0 10px 22px rgba(219,39,119,.3)}
.ld-btn:disabled{opacity:.6;cursor:default}
.ld-empty{text-align:center;padding:3rem 1rem;color:var(--muted)}
@media(prefers-reduced-motion:reduce){.ld-ticket{transition:none}}
</style>