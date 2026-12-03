{* Styles of the volume page, shared by the author view and the editors' preview. *}
<style>{literal}
.ocm-vol .ocm-vol-grid{display:grid;grid-template-columns:minmax(0,1fr) 280px;gap:32px;align-items:start}
@media (max-width:800px){.ocm-vol .ocm-vol-grid{grid-template-columns:1fr}}
.ocm-vol .ocm-box{border:1px solid var(--ocm-line);border-radius:6px;padding:14px 16px;margin-bottom:16px;background:#fff}
.ocm-vol .ocm-box h3{font-size:15px;margin:0 0 8px}
.ocm-vol .ocm-mine{border:2px solid var(--ocm-blue);background:#f4f8fc;display:flex;flex-wrap:wrap;gap:12px 16px;align-items:center;justify-content:space-between;margin:16px 0}
.ocm-vol .ocm-mine .t{font-weight:700;font-size:16px}
.ocm-vol .ocm-annc{border-left:4px solid #c98a00;background:#fffaf0;padding:10px 14px;margin:16px 0}
.ocm-vol .ocm-annc .b{white-space:pre-line;margin-top:4px}
.ocm-vol .ocm-annc details{margin-top:8px;font-size:14px}
.ocm-vol .ocm-bar{display:flex;height:14px;border-radius:7px;overflow:hidden;margin:10px 0 8px;background:var(--ocm-line)}
.ocm-vol .ocm-legend{display:flex;flex-wrap:wrap;gap:6px 14px;font-size:13px}
.ocm-vol .ocm-legend i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:5px;vertical-align:-1px}
.ocm-vol .c-notStarted{background:#c5d3e3}.ocm-vol .c-writing{background:#e9b949}.ocm-vol .c-review{background:#8a6fd1}.ocm-vol .c-accepted{background:#2f6b45}
.ocm-vol ul.ocm-tl{list-style:none;margin:0;padding:0}
.ocm-vol .ocm-tl li{position:relative;padding:0 0 14px 26px}
.ocm-vol .ocm-tl li::before{content:"";position:absolute;left:5px;top:6px;width:12px;height:12px;border-radius:50%;background:#fff;border:2px solid #aab4c0}
.ocm-vol .ocm-tl li::after{content:"";position:absolute;left:11px;top:20px;bottom:-4px;width:2px;background:var(--ocm-line)}
.ocm-vol .ocm-tl li:last-child::after{display:none}
.ocm-vol .ocm-tl li.done::before{background:#2f6b45;border-color:#2f6b45}
.ocm-vol .ocm-tl li.now::before{background:var(--ocm-blue);border-color:var(--ocm-blue);box-shadow:0 0 0 4px #d5e4f2}
.ocm-vol .ocm-tl .d{font-weight:700;display:inline-block;min-width:100px}
.ocm-vol .ocm-tl li.now .l{font-weight:700}
.ocm-vol .ocm-tl .you{font-size:12px;color:var(--ocm-blue);font-weight:700;margin-left:6px}
.ocm-vol dl.ocm-facts{display:grid;grid-template-columns:170px 1fr;margin:0;border-top:1px solid var(--ocm-line)}
.ocm-vol .ocm-facts dt,.ocm-vol .ocm-facts dd{margin:0;padding:9px 0;border-bottom:1px solid var(--ocm-line)}
.ocm-vol .ocm-facts dt{color:var(--ocm-mute);font-weight:600;font-size:14px;padding-right:12px}
.ocm-vol .ocm-pre{white-space:pre-line}
.ocm-vol .ocm-person{margin-bottom:10px}
.ocm-vol .ocm-big{font-size:26px;font-weight:700;color:var(--ocm-blue);line-height:1.2}
.ocm-vol .ocm-dl a{display:block;padding:6px 0;border-bottom:1px solid #eef0f3;text-decoration:none}
.ocm-vol .ocm-dl a:last-child{border-bottom:0}
.ocm-vol h3{margin:16px 0 4px}
.ocm-vol details{margin:12px 0}
.ocm-vol ol.ocm-toc{padding-left:22px;margin:8px 0}
{/literal}</style>
