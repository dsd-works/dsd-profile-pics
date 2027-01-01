// usage: node listing.js PLUGIN_DIR FRAUNCES INTER PHOTO_1 PHOTO_2 OUT_DIR
const {chromium}=require('playwright');const fs=require('fs');const [,,B,FR,IN,PH1,PH2,O]=process.argv;
const uri=(p,t)=>`data:${t};base64,`+fs.readFileSync(p).toString('base64');
const font=`@font-face{font-family:F;src:url(${uri(FR,'font/woff2')})}@font-face{font-family:I;src:url(${uri(IN,'font/woff2')})}@font-face{font-family:M;src:url(${uri(B+'/assets/fonts/monogram-sans.ttf','font/ttf')})}*{margin:0;box-sizing:border-box}img,svg{display:block}`;
const star=(s)=>`<svg width="${s}" height="${s}" viewBox="-146 -146 292 292" fill="#F5A623">${[0,45,90,135].map(a=>`<rect x="-146" y="-22" width="292" height="44" transform="rotate(${a})"/>`).join('')}</svg>`;
const P=i=>`<img src="${uri(`${B}/assets/portraits/portrait-${String(i).padStart(2,'0')}-512.png`,'image/png')}">`;
const R=f=>`<img src="${uri(f,'image/jpeg')}">`;
const M=(t,b,c)=>`<div class=m style="background:${b};color:${c}">${t}</div>`;
(async()=>{const b=await chromium.launch({channel:'chrome'});
for(const s of [256,128]){const p=await b.newPage({viewport:{width:s,height:s}});await p.setContent(`<style>${font}body{width:${s}px;height:${s}px;background:#19324B;display:grid;place-items:center}</style>${star(s*.66)}`);await p.screenshot({path:`${O}/icon-${s}x${s}.png`});}
for(const k of [1,2]){const p=await b.newPage({viewport:{width:772,height:250},deviceScaleFactor:k});await p.setContent(`<style>${font}body{width:772px;height:250px;background:#19324B;color:#F8F7F4;display:flex;overflow:hidden;font-family:I}.t{width:397px;padding-left:34px;align-self:center}h1{font:700 48px/50px F;margin-top:16px;white-space:nowrap}h1 span{display:block;font-size:12px;line-height:20px}p{font-size:17px;line-height:25px;margin-top:8px}.g{display:grid;grid-template-columns:repeat(3,125px);grid-auto-rows:125px}.g img{width:125px;height:125px;object-fit:cover}.m{display:grid;place-items:center;font:46px M}</style><div class=t>${star(44)}<h1>Profile Pics <span>by DSD Works</span></h1><p>Photos, monograms and portraits,<br>all from your own site.</p></div><div class=g>${P(3)}${M('JS','#F5A623','#19324B')}${R(PH1)}${R(PH2)}${P(8)}${M('Ω','#F8F7F4','#19324B')}</div>`);await p.evaluate(()=>document.fonts.ready);await p.screenshot({path:`${O}/banner-${772*k}x${250*k}.png`});}
await b.close()})()
