import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import * as T from 'three';

/** Ce que partagent les deux scènes 3D de l'accueil. */
gsap.registerPlugin(ScrollTrigger);
export { gsap, ScrollTrigger, T };
export const $ = (selector) => document.querySelector(selector);
export const V3 = (x, y, z) => new T.Vector3(x, y, z);
export const still = matchMedia('(prefers-reduced-motion:reduce)').matches;
export const dark = () => document.documentElement.dataset.mode === 'dark';
export const lin = (hex) => new T.Color(hex).convertSRGBToLinear();
export const make=id=>{const cv=$(id),r=new T.WebGLRenderer({canvas:cv,antialias:true,alpha:true});r.setPixelRatio(Math.min(devicePixelRatio,2));r.outputEncoding=T.sRGBEncoding;r.shadowMap.enabled=true;r.shadowMap.type=T.PCFSoftShadowMap;const s=new T.Scene(),c=new T.PerspectiveCamera(32,1,.1,80);
 const o={cv,r,s,c,on:false,fit:null};new ResizeObserver(()=>{const w=cv.clientWidth,h=cv.clientHeight;if(!w||!h)return;r.setSize(w,h,false);c.aspect=w/h;c.updateProjectionMatrix();o.fit&&o.fit(w,h);o.draw&&o.draw()}).observe(cv);new IntersectionObserver(e=>o.on=e[0].isIntersecting).observe(cv);return o};
export const light=(s,x,y,z,k,size)=>{const l=new T.DirectionalLight(0xffffff,k);l.position.set(x,y,z);l.castShadow=true;l.shadow.mapSize.set(1024,1024);const a=l.shadow.camera;a.left=a.bottom=-size;a.right=a.top=size;l.shadow.bias=-.0006;l.shadow.normalBias=.03;s.add(l);return l};
