import { ref } from 'vue';
import Pusher from 'pusher-js';

export type Notice={id:number;title:string;context:string;type:string;read:boolean;when:string;today:boolean;time:string};
export type Feed={rows:Notice[];unread:number;page:number;last_page:number};
export type Realtime={key:string;host?:string|null;port:number;scheme:string;channel:string};
const recent=ref<Notice[]>([]),unread=ref(0),tick=ref(0),connected=ref(false),failed=ref(false),reconnecting=ref(false),loaded=ref(false),sessionEpoch=ref(0);
let client:Pusher|null=null,identity:string|null=null,interval:number|undefined,grace:number|undefined,sequence=0,inflight:Promise<void>|null=null,queued=false,controller:AbortController|null=null;
const csrf=()=>decodeURIComponent(document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=')||'');
export async function noticeJson<T>(url:string,method='GET',body?:unknown,signal?:AbortSignal):Promise<T>{
    const r=await fetch(url,{method,cache:'no-store',credentials:'same-origin',signal,headers:{Accept:'application/json','Content-Type':'application/json','X-XSRF-TOKEN':csrf()},...(body===undefined?{}:{body:JSON.stringify(body)})});
    if(!r.ok){const error=await r.json().catch(()=>({}));throw error;}return r.json() as Promise<T>;
}
function refresh():Promise<void>{
    if(!identity)return Promise.resolve();
    if(inflight){queued=true;return inflight;}
    const seq=sequence;
    controller=new AbortController();
    const signal=controller.signal;
    inflight=(async()=>{
        try{
            const d=await noticeJson<Feed>('/notifications/feed?recent=1','GET',undefined,signal);
            if(seq!==sequence)return;
            recent.value=d.rows;unread.value=d.unread;failed.value=false;loaded.value=true;tick.value++;
        }catch{
            if(seq===sequence&&!signal.aborted)failed.value=true;
        }finally{
            if(seq===sequence){
                inflight=null;controller=null;
                if(queued){queued=false;void refresh();}
            }
        }
    })();
    return inflight;
}
function clearGrace(){if(grace!==undefined)window.clearTimeout(grace);grace=undefined;}
function delayed(seq:number){
    if(grace!==undefined||reconnecting.value)return;
    grace=window.setTimeout(()=>{grace=undefined;if(seq===sequence&&!connected.value)reconnecting.value=true;},1500);
}
function stop(){
    sequence++;identity=null;controller?.abort();controller=null;inflight=null;queued=false;
    client?.disconnect();client=null;clearGrace();
    connected.value=false;reconnecting.value=false;failed.value=false;loaded.value=false;recent.value=[];unread.value=0;sessionEpoch.value++;
    if(interval!==undefined)window.clearInterval(interval);interval=undefined;
    window.removeEventListener('focus',refresh);window.removeEventListener('online',refresh);document.removeEventListener('visibilitychange',visible);
}
function visible(){if(document.visibilityState==='visible')void refresh();}
function start(userId:number,config:Realtime|null){
    const key=JSON.stringify([userId,config?.channel,config?.key,config?.host,config?.port,config?.scheme]);
    // Navigation/remount is not a new authenticated session.
    if(identity===key)return;
    stop();identity=key;
    const seq=sequence;
    void refresh();
    // Periodic reconciliation also recovers a lost signal while the socket appears connected.
    interval=window.setInterval(()=>{if(document.visibilityState==='visible')void refresh()},15000);
    window.addEventListener('focus',refresh);window.addEventListener('online',refresh);document.addEventListener('visibilitychange',visible);
    if(!config?.key)return;
    delayed(seq);
    try{
        const host=config.host||window.location.hostname;
        const socket=new Pusher(config.key,{cluster:'mt1',wsHost:host,wsPort:config.port,wssPort:config.port,forceTLS:config.scheme==='https',enabledTransports:['ws','wss'],disableStats:true,channelAuthorization:{endpoint:'/broadcasting/auth',transport:'ajax',headersProvider:()=>({'X-XSRF-TOKEN':csrf()})}});
        client=socket;
        const live=()=>seq===sequence&&client===socket;
        socket.connection.bind('state_change',(state:{current:string})=>{
            if(!live())return;
            if(state.current!=='connected'){connected.value=false;delayed(seq);}
        });
        const ch=socket.subscribe('private-'+config.channel);
        ch.bind('pusher:subscription_succeeded',()=>{if(!live())return;clearGrace();connected.value=true;reconnecting.value=false;void refresh();});
        ch.bind('pusher:subscription_error',()=>{if(!live())return;connected.value=false;delayed(seq);void refresh();});
        ch.bind('notices.changed',()=>{if(live())void refresh();});
    }catch{connected.value=false;delayed(seq);}
}
async function markAll(){const seq=sequence;await noticeJson('/notifications/read-all','POST',{});if(seq===sequence)await refresh();}
export function useNoticeCenter(){return {recent,unread,tick,connected,failed,reconnecting,loaded,sessionEpoch,start,stop,refresh,markAll};}
