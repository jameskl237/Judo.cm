import { JUDOKA } from './judoka';
import { $, dark, gsap, light, lin, make, ScrollTrigger, still, T, V3 } from './scene';

/** Accueil : ippon seoi nage en 3D, piloté par le défilement. Code repris de la maquette « accueil 3D ». */
const B=make('#c2');B.s.fog=new T.Fog(0xffffff,9,14);B.s.add(new T.HemisphereLight(0xffffff,0xbfcbc2,.5));{const l=light(B.s,2.5,6,4.5,.62,3.2);l.shadow.mapSize.set(2048,2048);l.shadow.normalBias=.02;l.shadow.radius=5;const r=new T.DirectionalLight(0xffffff,.16);r.position.set(-4,3,-4);B.s.add(r)}
const Y=V3(0,1,0),mg=new T.BoxGeometry(.985,.12,.985),mats=new T.InstancedMesh(mg,new T.MeshStandardMaterial({roughness:.9}),225),dm=new T.Object3D(),mc=[];mats.receiveShadow=true;B.s.add(mats);
for(let i=0;i<225;i++){const X=i%15-7,Z=(i/15|0)-7;mc.push([X-.4,Z]);mats.setColorAt(i,lin([,,,,'#CE1126'][Math.max(Math.abs(X),Math.abs(Z))]||(Math.max(Math.abs(X),Math.abs(Z))<4?'#FCD116':'#F3F5F1')))}
const under=new T.MeshBasicMaterial({color:lin('#b9a25a')});{const u=new T.Mesh(new T.PlaneGeometry(40,40),under);u.rotation.x=-Math.PI/2;u.position.y=-.03;B.s.add(u)}
// Judoka : un maillage continu, 15 os, peau et judogi déformés ensemble
const dec=(s,C)=>{const b=atob(s),u=new Uint8Array(b.length);for(let i=0;i<b.length;i++)u[i]=b.charCodeAt(i);return new C(u.buffer)};
const geo={};for(const k in JUDOKA){const d=JUDOKA[k],q=new T.BufferGeometry(),ps=dec(d.p,Int16Array),nr=dec(d.n,Int8Array),ao=dec(d.a,Uint8Array),n=ps.length/3,c=new Float32Array(n*3),P=new Float32Array(n*3),R=new Float32Array(n*3);
 for(let i=0;i<n*3;i++){P[i]=ps[i]/30000;R[i]=nr[i]/127;c[i]=ao[i/3|0]/255}
 const w=dec(d.w,Uint8Array),W=new Float32Array(n*4);for(let i=0;i<n;i++){const s=w[i*4]+w[i*4+1]+w[i*4+2]+w[i*4+3]||1;for(let j=0;j<4;j++)W[i*4+j]=w[i*4+j]/s}
 q.setAttribute('position',new T.BufferAttribute(P,3));q.setAttribute('normal',new T.BufferAttribute(R,3));q.setAttribute('color',new T.BufferAttribute(c,3));q.setAttribute('skinIndex',new T.BufferAttribute(new Uint16Array(dec(d.i,Uint8Array)),4));q.setAttribute('skinWeight',new T.BufferAttribute(W,4));q.setIndex(new T.BufferAttribute(dec(d.f,Uint16Array),1));geo[k]=q}
const RA=[V3(0,-.643,-.766),V3(0,-.643,.766)],DN=V3(0,-1,0),RP=[V3(),V3(),V3(0,.56,0)];
for(const j of[0,1]){const z=j?.2:-.2;RP[3+j]=V3(0,.46,z);RP[5+j]=RP[3+j].clone().addScaledVector(RA[j],.29);RP[7+j]=RP[3+j].clone().addScaledVector(RA[j],.58);const h=j?.1:-.1;RP[9+j]=V3(0,-.03,h);RP[11+j]=V3(0,-.43,h);RP[13+j]=V3(0,-.86,h)}
const fighter=(S,gi,be,sk)=>{const bones=RP.map(p=>{const b=new T.Bone();b.position.copy(p);S.add(b);b.updateMatrixWorld(true);return b}),sq=new T.Skeleton(bones);
 const M={gi:[gi,.86],belt:[be,.75],skin:[sk,.52],hair:['#0f0c0a',.95],eye:['#e9e4dc',.25]};
 for(const k in M){const m=new T.MeshStandardMaterial({color:lin(M[k][0]),roughness:M[k][1],vertexColors:true,skinning:true});
  if(k=='gi'||k=='belt')m.onBeforeCompile=s=>{s.vertexShader=s.vertexShader.replace('#include <common>','#include <common>\nvarying vec3 vR;').replace('#include <begin_vertex>','#include <begin_vertex>\nvR=position;');s.fragmentShader=s.fragmentShader.replace('#include <common>','#include <common>\nvarying vec3 vR;').replace('#include <color_fragment>','#include <color_fragment>\nvec3 w=vR*560.;float g=sin(w.y+w.x)*sin(w.y-w.x+w.z*1.4);diffuseColor.rgb*=1.-.1*(1.-smoothstep(.6,2.2,fwidth(w.y)+fwidth(w.x)))*(.5-.5*g);')};
  const o=new T.SkinnedMesh(geo[k],m);o.castShadow=o.receiveShadow=true;o.frustumCulled=false;S.add(o);o.bind(sq,new T.Matrix4())}
 return {b:bones,arms:[{},{}],legs:[{},{}]}};
const Q=()=>new T.Quaternion(),swing=(a,b)=>Q().setFromUnitVectors(a,b);
// Rotation d'un os sans torsion parasite, à partir de son parent
const put=(b,p,q)=>{b.position.copy(p);b.quaternion.copy(q)};
const chain=(f,a,l,j,qp,rest,s,m,e,qe)=>{const u=m.clone().sub(s).normalize(),v=e.clone().sub(m).normalize(),r=rest.clone().applyQuaternion(qp),q1=swing(r,u).multiply(qp),q2=swing(u,v).multiply(q1);put(f.b[a+j],s,q1);put(f.b[l+j],m,q2);put(f.b[(a==3?7:13)+j],e,qe||q2);return q2};
const tori=fighter(B.s,'#1E3FB8','#17171c','#6b4128'),uke=fighter(B.s,'#f4f3ee','#17171c','#4f2f1e');
const ik=(o,s,t,l1,l2,hint)=>{const d=t.clone().sub(s);let L=d.length();d.divideScalar(L||1);L=Math.min(L,(l1+l2)*.985);const e=s.clone().addScaledVector(d,L),c=(l1*l1+L*L-l2*l2)/(2*L),h=Math.sqrt(Math.max(0,l1*l1-c*c)),p=hint.clone().addScaledVector(d,-hint.dot(d)).normalize();o.s=s;o.t=e;o.m=s.clone().addScaledVector(d,c).addScaledVector(p,h);return e};
// Pied : à plat au sol, puis pointe tendue dans l'axe du tibia quand la jambe s'envole
const legq=(f,j,F,k)=>{const l=f.legs[j],g=chain(f,9,11,j,F.qp,DN,l.s,l.m,l.t),air=g.clone().multiply(new T.Quaternion().setFromAxisAngle(V3(0,0,1),-.75));if(k<1){const c=l.t.clone();c.y=.07;f.b[13+j].quaternion.copy(F.q).slerp(air,k)}else f.b[13+j].quaternion.copy(air)};
const S=[0,.27,.52,.78,1],TK=[[-.42,.86,0,.12],[-.52,.84,0,-.06],[-.06,.62,Math.PI,.4],[.02,.8,Math.PI,1.15],[.08,.8,Math.PI,1.05]],UK=[[.42,.86,0,.12],[.32,.9,0,.36],[.3,.9,0,.5],[-.26,1.42,2.1,.25],[-1.12,.17,4.712,0]];
const pose=t=>{let i=0;while(i<3&&t>S[i+1])i++;const k=Math.min(1,Math.max(0,(t-S[i])/(S[i+1]-S[i]))),s=k*k*(3-2*k),f=k*k,mx=(K,j,e=s)=>K[i][j]+(K[i+1][j]-K[i][j])*e;
 const lk=(...v)=>v[i].clone().lerp(v[i+1],s),z=V3(0,0,1);
 const frame=(p,yaw,flip,lean)=>{const q=new T.Quaternion().setFromAxisAngle(z,flip).multiply(new T.Quaternion().setFromAxisAngle(Y,yaw)),qb=q.clone().multiply(new T.Quaternion().setFromAxisAngle(z,-lean));return{q,b:(a,b,c)=>V3(a,b,c).applyQuaternion(qb).add(p),r:(a,b,c)=>V3(a,b,c).applyQuaternion(q).add(p),d:(a,b,c)=>V3(a,b,c).applyQuaternion(q),qb,p}};
 const l=i==3;const tf=frame(V3(mx(TK,0),mx(TK,1),0),mx(TK,2),0,mx(TK,3)),uf=frame(V3(mx(UK,0,l?k:s),mx(UK,1,l?f:s),0),Math.PI,mx(UK,2,l?k:s),mx(UK,3));
 const back=mx([[0,0],[0,.05],[0,.12],[0,.42],[0,.3]],1),ub=mx([[0,0],[0,.02],[0,.05],[0,.3],[0,.12]],1);
 for(const [F,k] of [[tf,back],[uf,ub]]){F.qp=F.qb.clone().slerp(F.q,k);}
 const look=(F,x)=>F.qb.clone().multiply(new T.Quaternion().setFromAxisAngle(z,x));
 for(const [f,F,x] of [[tori,tf,mx([[0,.05],[0,.1],[0,-.05],[0,-.1],[0,.25]],1)],[uke,uf,mx([[0,.05],[0,.12],[0,.1],[0,-.45],[0,-.4]],1)]]){put(f.b[0],F.p,F.qp);put(f.b[1],F.p,F.qb);put(f.b[2],F.b(0,.56,0),look(F,x))}
 const uk=i<1?0:i==1?s*.35:i==2?.35+s*.65:1;
 // jambes
 const y0=.07,tx=F=>F.p.x;for(const j of[0,1]){const q=j?1:-1;
  const foot=lk(V3(-.42+(j?.18:-.14),y0,.17*q),V3(-.55+(j?.24:-.2),y0,.18*q),V3(-.06+(j?.02:-.02),y0,-.19*q),V3(-.02,y0,-.2*q),V3(.02+(j?-.05:.05),y0,-.21*q));
  let e=ik(tori.legs[j],tf.r(0,-.03,.1*q),foot,.43,.43,tf.d(1,.15,.12*q),.86);legq(tori,j,tf,0);
  const uw=lk(V3(.42+(j?-.16:.14),y0,-.17*q),V3(.5+(j?-.06:.1),y0,-.16*q),V3(.5+(j?0:.1),y0+.03,-.15*q),uf.r(.12+(j?.2:-.05),-.8,.2*q),uf.r(j?.42:.1,j?-.62:-.8,.24*q));
  e=ik(uke.legs[j],uf.r(0,-.03,.1*q),uw,.43,.43,uf.d(1,.1,.15*q),.86);legq(uke,j,uf,uk)}
 // bras : 1 = droit
 const down=V3(0,-1,0),lap=tf.b(.17,.4,-.08),slT=tf.b(.24,.28,.26);
 const ur=ik(uke.arms[1],uf.b(0,.46,.2),lk(lap,lap,tf.b(.3,.42,.06),tf.b(.34,.36,.04),tf.b(.42,.1,0)),.29,.29,i>1?uf.d(1,.3,.2):down,.8);
 ik(uke.arms[0],uf.b(0,.46,-.2),lk(slT,slT,uf.b(.3,.2,-.3),uf.b(.4,.6,-.3),uf.b(.02,.2,-.72)),.29,.29,i>1?uf.d(.2,.1,-1):down,.8);
 const uel=uke.arms[1].m,fore=uel.clone().lerp(ur,.75);
 ik(tori.arms[0],tf.b(0,.46,-.2),lk(uel.clone().add(V3(0,.04,.05)),uel.clone().add(V3(0,.04,.05)),fore,fore,ur),.29,.29,V3(0,-1,.3),.8);
 ik(tori.arms[1],tf.b(0,.46,.2),lk(uf.b(.17,.4,-.08),uf.b(.17,.42,-.08),uel.clone(),uel.clone(),fore),.29,.29,V3(0,-1,-.3),.8);
 for(const [f,F] of [[tori,tf],[uke,uf]])for(const j of[0,1]){const a=f.arms[j];chain(f,3,5,j,F.qb,RA[j],a.s,a.m,a.t)}
 // onde d'impact dans le tatami
 const w=Math.max(0,(t-.95)/.05);mc.forEach(([X,Z],i)=>{const d=Math.hypot(X+.9,Z),hh=w*Math.sin(d*2.1-w*2.2)*.04*Math.exp(-d*.22)*T.MathUtils.smoothstep(d,.9,2.4);dm.position.set(X,-.06+hh,Z);dm.rotation.set(0,0,hh*.5);dm.updateMatrix();mats.setMatrixAt(i,dm.matrix)});mats.instanceMatrix.needsUpdate=true};
let cur=0,dist=6;const cam=(t,d)=>{const g=.55-t*1.0,e=Math.max(0,(t-.78)/.22),x=.5*e;d+=B.c.aspect<1?1.5*e:0;B.c.position.set(Math.sin(g)*d-.25*t-x,1.45+t*.9,Math.cos(g)*d);B.c.lookAt(-.3*t-x,1.12-.02*t-(t>.8?(t-.8)*.8:0),0)};
B.fit=(w,h)=>{dist=Math.max(6.2,2.25/2/Math.tan(T.MathUtils.degToRad(16))/(w/h)+.8);B.s.fog.near=dist+2.8;B.s.fog.far=dist+8};
B.draw=()=>{pose(cur);cam(cur,dist);B.r.render(B.s,B.c)};
B.fit(B.cv.clientWidth,B.cv.clientHeight);B.draw();
const sb=[...$('#steps').children],pr={v:0},mark=()=>{const i=cur<.14?0:cur<.4?1:cur<.62?2:3;sb.forEach((e,j)=>j==i?e.setAttribute('aria-current','step'):e.removeAttribute('aria-current'))};mark();
const tr=ScrollTrigger.create({trigger:'#academie',start:'top top',end:'bottom bottom',onUpdate:s=>gsap.to(pr,{v:Math.min(1,s.progress*1.12),duration:still?0:.5,overwrite:true,onUpdate(){cur=pr.v;mark();still&&B.draw()}})});
sb.forEach((e,i)=>e.onclick=()=>scrollTo({top:tr.start+(tr.end-tr.start)*[0,.27,.52,1][i]/1.12+(i==3?0:2),behavior:still?'auto':'smooth'}));
const theme=()=>{const d=dark();B.s.fog.color.set(d?'#0F1613':'#ffffff');under.color.copy(lin(d?'#0c120f':'#b9a25a'));const o=lin(d?'#1C2822':'#F3F5F1');mc.forEach((_,i)=>{if(Math.max(Math.abs(i%15-7),Math.abs((i/15|0)-7))>4)mats.setColorAt(i,o)});mats.instanceColor.needsUpdate=true;still&&B.draw()};addEventListener('judo-mode',theme);theme();
if(!still)gsap.ticker.add(()=>{B.on&&B.draw()});
