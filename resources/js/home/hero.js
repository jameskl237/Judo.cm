import { $, dark, gsap, light, lin, make, ScrollTrigger, still, T, V3 } from './scene';

/** Accueil : le mot JUDO, l'étoile et la ceinture qui se noue. Code repris de la maquette « accueil 3D ». */
const A=make('#c1'),G=new T.Group();A.s.add(G,new T.HemisphereLight(0xffffff,0x9fd8c0,.6));light(A.s,-4,7,8,.8,6);
const hook=(w,h,k,left)=>{const R=.56,r=R-k<.1?.1:R-k,s=new T.Shape();s.moveTo(0,left);s.lineTo(0,R);s.absarc(R,R,R,Math.PI,1.5*Math.PI);s.lineTo(w-R,0);s.absarc(w-R,R,R,1.5*Math.PI,2*Math.PI);s.lineTo(w,h);s.lineTo(w-k,h);s.lineTo(w-k,k+r);s.absarc(w-k-r,k+r,r,0,-.5*Math.PI,true);s.lineTo(k+r,k);s.absarc(k+r,k+r,r,1.5*Math.PI,Math.PI,true);s.lineTo(k,left);s.closePath();return s};
const rr=(P,x,y,w,h,l,r)=>{const p=new P();p.moveTo(x+l,y);p.lineTo(x+w-r,y);p.absarc(x+w-r,y+r,r,-.5*Math.PI,0);p.lineTo(x+w,y+h-r);p.absarc(x+w-r,y+h-r,r,0,.5*Math.PI);p.lineTo(x+l,y+h);if(l)p.absarc(x+l,y+h-l,l,.5*Math.PI,Math.PI);p.lineTo(x,y+l);if(l)p.absarc(x+l,y+l,l,Math.PI,1.5*Math.PI);return p};
const W=1.42,HH=3.1,K=.47,D=rr(T.Shape,0,0,W,HH,0,.62),O=rr(T.Shape,0,0,W,HH,.6,.6);D.holes.push(rr(T.Path,K,K,W-2*K,HH-2*K,0,.2));O.holes.push(rr(T.Path,K,K,W-2*K,HH-2*K,.2,.2));
// Supprime les points doublés, sinon le biseau se déchire
const clean=s=>{const f=p=>{const o=[];for(const q of p)if(!o.length||q.distanceTo(o[o.length-1])>.004)o.push(q);if(o[0].distanceTo(o[o.length-1])<.004)o.pop();return o},n=new T.Shape(f(s.getPoints(20)));n.holes=s.holes.map(h=>new T.Path(f(h.getPoints(20))));return n};
const lm=new T.MeshStandardMaterial({color:lin('#0B7A55'),roughness:.38,metalness:.05}),letters=[hook(W,HH,K,.85),hook(W,HH,K,HH),D,O].map((s,i)=>{const g=new T.ExtrudeGeometry(clean(s),{depth:.62,bevelEnabled:true,bevelSize:.035,bevelThickness:.035,bevelSegments:3});g.translate(-W/2,-HH/2,-.31);const m=new T.Mesh(g,lm);m.position.x=(i-1.5)*1.74;m.castShadow=m.receiveShadow=true;m.userData.k=still?1:0;G.add(m);return m});
const ss=new T.Shape();for(let i=0;i<10;i++){const r=i%2?1.75:4.2,a=Math.PI/2+i*Math.PI/5;ss[i?'lineTo':'moveTo'](Math.cos(a)*r,Math.sin(a)*r)}
const sm=new T.MeshStandardMaterial({color:lin('#FCD116'),roughness:.6}),star=new T.Mesh(new T.ExtrudeGeometry(ss,{depth:.5,bevelSize:.08,bevelThickness:.08,bevelSegments:2}),sm);star.position.set(0,0,-4.2);A.s.add(star);
// Ruban : N sections de 4 faces, recalculé à chaque image
const N=420,bg=new T.BufferGeometry(),bp=new Float32Array(N*24),uv=new Float32Array(N*16),ix=[];
for(let i=0;i<N;i++){for(let f=0;f<4;f++){const a=(i*8+f*2);uv.set([i/N*60,f%2?.5:0,i/N*60,f%2?.5:1],a*2);if(i<N-1){const b=a+8;ix.push(a,b,a+1,a+1,b,b+1)}}}
bg.setAttribute('position',new T.BufferAttribute(bp,3).setUsage(T.DynamicDrawUsage));bg.setAttribute('uv',new T.BufferAttribute(uv,2));bg.setIndex(ix);
const tc=document.createElement('canvas');tc.width=64;tc.height=128;const x=tc.getContext('2d');x.fillStyle='#fff';x.fillRect(0,0,64,128);for(let i=1;i<9;i++){x.fillStyle='rgba(90,90,110,.34)';x.fillRect(0,i*14.2-1.5,64,3)}for(let i=0;i<8;i++){x.fillStyle='rgba(0,0,0,.05)';x.fillRect(i*8,0,3,128)}
const tx=new T.CanvasTexture(tc);tx.wrapS=T.RepeatWrapping;tx.encoding=T.sRGBEncoding;tx.anisotropy=8;
const bm=new T.MeshStandardMaterial({color:0xffffff,map:tx,roughness:.8,side:T.DoubleSide}),belt=new T.Mesh(bg,bm);belt.castShadow=belt.receiveShadow=true;belt.frustumCulled=false;G.add(belt);
const ks=rr(T.Shape,-.36,-.27,.72,.54,.12,.12),kg=new T.ExtrudeGeometry(clean(ks),{depth:.12,bevelSize:.07,bevelThickness:.09,bevelSegments:6});{const u=kg.attributes.uv;for(let i=0;i<u.count;i++)u.setXY(i,u.getX(i)*2.4,u.getY(i)*1.3+.5)}
const knot=new T.Mesh(kg,bm);knot.castShadow=true;G.add(knot);
const st={tie:still?1:0,scroll:0,rx:.1,ry:-.2,mx:0,my:0,drag:0};
const P=Array.from({length:N},()=>V3()),M=Array.from({length:N},()=>V3()),a=V3(),b=V3(),n1=V3(),n2=V3(),tg=V3(),wd=V3();
const tied=(u,t,p,n)=>{const sw=still?0:Math.sin(t*1.3)*.1;
 if(u<.12||u>.88){const L=u<.12,k=L?1-u/.12:(u-.88)/.12,s=L?-1:1;p.set(s*(k*.62+k*k*(.22+sw*s)),-k*2.05-.02,1.22+Math.sin(k*3)*.2+k*k*sw);n.set(s*.15*k,.12,1)}
 else{const s=(u-.12)/.76,h=s*4*Math.PI,q=1+.05*s;p.set(Math.sin(h)*3.95*q,(s-.5)*.1,Math.cos(h)*1.12*q);n.set(Math.sin(h)/3.95,0,Math.cos(h)/1.12)}n.normalize()};
const loose=(u,t,p,n)=>{const h=u*7+t*.45;p.set((u-.5)*11.5,Math.sin(h)*1.25+(u-.5)*1.2,Math.cos(h*1.0)*1.7+.2);n.set(.2*Math.sin(h*.7),Math.cos(h*.8),Math.sin(h*.8)).normalize()};
const shape=t=>{const e=Math.max(0,st.tie*(1-st.scroll));
 for(let i=0;i<N;i++){const u=i/(N-1),k=T.MathUtils.smoothstep(e*1.6-Math.abs(u-.5)*1.2,0,1);tied(u,t,a,n1);loose(u,t,b,n2);P[i].lerpVectors(b,a,k);M[i].lerpVectors(n2,n1,k).normalize()}
 for(let i=0;i<N;i++){tg.subVectors(P[Math.min(N-1,i+1)],P[Math.max(0,i-1)]).normalize();wd.crossVectors(tg,M[i]).normalize().multiplyScalar(.2);const n=n1.crossVectors(wd,tg).normalize().multiplyScalar(.032),p=P[i];let j=i*24;
  const q=(s,r)=>{bp[j++]=p.x+wd.x*s+n.x*r;bp[j++]=p.y+wd.y*s+n.y*r;bp[j++]=p.z+wd.z*s+n.z*r};q(1,1);q(-1,1);q(-1,1);q(-1,-1);q(-1,-1);q(1,-1);q(1,-1);q(1,1)}
 bg.attributes.position.needsUpdate=true;bg.computeVertexNormals();const z=T.MathUtils.smoothstep(e,.8,1);knot.visible=z>.01;knot.scale.setScalar(z);knot.rotation.set(0,0,-.1);knot.position.set(0,-.02,1.17)};
// Poussière de magnésie
const dp=new Float32Array(270).map((_,i)=>(Math.random()-.5)*[14,8,7][i%3]),dg=new T.BufferGeometry();dg.setAttribute('position',new T.BufferAttribute(dp,3));const dust=new T.Points(dg,new T.PointsMaterial({color:0xffffff,size:.035,transparent:true,opacity:.7}));A.s.add(dust);
A.fit=(w,h)=>{const z=$('#zone'),H0=z.offsetHeight,c=z.offsetTop+H0/2,wpp=Math.max(9.1/(w*.94),4.35/(H0*.94)),vh=wpp*h;A.c.position.z=vh/2/Math.tan(T.MathUtils.degToRad(16))+1;const y=(h/2-c)*wpp;G.position.y=y+.3;star.position.y=y*1.25;$('#hero').classList.add('ready')};
A.draw=(t=0)=>{shape(t);G.rotation.set(st.rx+st.my*.12+st.scroll*.5,st.ry+st.mx*.32+(still?0:Math.sin(t*.5)*.05),0);star.rotation.set(0,still?0:Math.sin(t*.35)*.5+st.mx*.3,st.scroll*1.2);dust.rotation.y=t*.02;letters.forEach((m,i)=>{const k=m.userData.k;m.position.y=(1-k)*7+(still?0:Math.sin(t*.9+i*.7)*.03);m.rotation.x=(1-k)*3.2;m.rotation.y=(1-k)*(i%2?1.5:-1.5)});A.r.render(A.s,A.c)};
const bb=[...$('#belts').children];let grade=bb.find(el=>el.getAttribute('aria-pressed')=='true').dataset.color;
// La ceinture noire s'éclaircit en mode sombre, sinon elle disparaît.
const bc=()=>lin(dark()&&grade=='#1c1c21'?'#33333c':grade);bm.color.copy(bc());
bb.forEach(el=>el.onclick=()=>{bb.forEach(o=>o.setAttribute('aria-pressed',o==el));$('#gname').textContent=el.getAttribute('aria-label');
 grade=el.dataset.color;const k=bc();gsap.to(bm.color,{r:k.r,g:k.g,b:k.b,duration:still?0:.7,onUpdate:()=>still&&A.draw()});
 if(!still){const o={v:0},b=st.ry;gsap.to(o,{v:1,duration:1.5,ease:'expo.out',onUpdate(){st.ry=b+(o.v<1?o.v*Math.PI*2:0)},onComplete(){st.ry=b}})}});
let want=1;const tieTo=v=>{want=v;$('#tie').textContent=$('#tie').dataset[v?'untie':'tie'];gsap.to(st,{tie:v,duration:still?0:2,ease:'power3.inOut',overwrite:'auto',onUpdate:()=>still&&A.draw()})};dust.material.color.set('#0B7A55');$('#tie').onclick=()=>tieTo(want?0:1);
if(!still){gsap.to(letters.map(m=>m.userData),{k:1,duration:1.3,stagger:.12,ease:'expo.out'});gsap.to(st,{tie:1,duration:2,delay:.5,ease:'power3.inOut'})}
let last=null;A.cv.onpointerdown=e=>{last=e.clientX;A.cv.setPointerCapture(e.pointerId)};A.cv.onpointerup=A.cv.onpointercancel=()=>last=null;
$('#hero').addEventListener('pointermove',e=>{if(last!==null){st.ry+=(e.clientX-last)*.008;last=e.clientX;still&&A.draw()}else if(e.pointerType=='mouse'&&!still)gsap.to(st,{mx:e.clientX/innerWidth-.5,my:e.clientY/innerHeight-.5,duration:.8,overwrite:'auto'})});
if(!still)ScrollTrigger.create({trigger:'#hero',start:'top top',end:'bottom top',onUpdate:s=>st.scroll=s.progress});
document.fonts.ready.then(()=>{A.fit(A.cv.clientWidth,A.cv.clientHeight);still&&A.draw();ScrollTrigger.refresh()});
const theme=()=>{gsap.killTweensOf(bm.color);bm.color.copy(bc());lm.color.copy(lin(dark()?'#129468':'#0B7A55'));dust.material.color.set(dark()?'#ffffff':'#0B7A55');still&&A.draw()};addEventListener('judo-mode',theme);theme();
if(!still)gsap.ticker.add(t=>{A.on&&A.draw(t)});
// Le tableau du combat change de hauteur avec les vraies données.
new ResizeObserver(()=>ScrollTrigger.refresh()).observe($('#board'));
