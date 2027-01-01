<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useFootball } from '@/composables/useFootball';

type Match = { id:number; competition_id:number; competition:string; home:string; away:string; phase:string; kickoff:string|null; kickoff_iso:string|null; venue:string|null; status:string; score:[number,number]|null };
type Table = { key:string; rows:{name:string; rank:number|null; p:number; gd:number; pts:number}[] };
type Center = { state:string; season:string|null; history:string|null; competition:{id:number;name:string}|null; featured:Match|null; fixtures:Match[]; tables:Table[]; champion:string|null; news:{id:number;title:string;body:string;date:string}[]; updated:string; server_now?:string };

const props = defineProps<{ matchCenter:Center }>();
const { user, locale, theme, t } = useFootball();
const homeTheme=ref<'light'|'dark'>(theme.value);
const preferenceBusy=ref(false),preferenceError=ref(false);
watch(theme,(next)=>{homeTheme.value=next;});
watch(homeTheme,(next)=>document.documentElement.classList.toggle('dark',next==='dark'));
async function saveHomePreference(nextLocale:'en'|'my',nextTheme:'light'|'dark'){
    const xsrf=document.cookie.split('; ').find(cookie=>cookie.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length);
    if(!xsrf)throw new Error('Missing preference token');
    const response=await fetch('/preferences',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-XSRF-TOKEN':decodeURIComponent(xsrf)},body:JSON.stringify({locale:nextLocale,theme:nextTheme})});
    if(!response.ok)throw new Error('Preference could not be saved');
    const saved=await response.json();if(saved.theme!==nextTheme||saved.locale!==nextLocale)throw new Error('Preference did not persist');
}
async function setHomeTheme(){
    if(preferenceBusy.value)return; preferenceBusy.value=true;preferenceError.value=false;
    const previous=homeTheme.value;const next=previous==='dark'?'light':'dark';
    homeTheme.value=next;
    try{await saveHomePreference(locale.value,next);}catch{homeTheme.value=previous;preferenceError.value=true;}finally{preferenceBusy.value=false;}
}
async function setHomeLocale(){
    if(preferenceBusy.value)return;preferenceBusy.value=true;preferenceError.value=false;
    try{await saveHomePreference(locale.value==='my'?'en':'my',homeTheme.value);sessionStorage.setItem('ucsh-home-scroll',String(window.scrollY));window.location.reload();}
    catch{preferenceError.value=true;preferenceBusy.value=false;}
}
const data = ref(props.matchCenter);
watch(() => props.matchCenter, value => { data.value=value; });
const menu = ref(false), paused = ref(false), failed = ref(false);
const journey = ref<HTMLElement|null>(null), hero = ref<HTMLElement|null>(null), pitch = ref<HTMLElement|null>(null);
const progress = ref(0), reduced = ref(false);
const sceneHeight=ref(653), headerHeight=ref(67), travel=ref(980), settleDistance=ref(140), scrollOffset=ref(0);
const revealEnd=1.35; const fullTravel=computed(()=>Math.round(travel.value*revealEnd)); const sceneStyle=computed(()=>({'--scene-height':sceneHeight.value+'px','--header-height':headerHeight.value+'px','--travel':fullTravel.value+'px','--settle-distance':settleDistance.value+'px'}));
const clamp=(n:number)=>Math.min(1,Math.max(0,n));
const lerp=(from:number,to:number,p:number)=>from+(to-from)*p;
const phase=(start:number,end:number)=>clamp((progress.value-start)/(end-start));
const points=(keyframes:number[][])=>{const p=progress.value;const i=keyframes.findIndex(k=>p<=k[0]!);if(i<=0)return keyframes[i===0?0:keyframes.length-1]!.slice(1);const a=keyframes[i-1]!,b=keyframes[i]!;const u=clamp((p-a[0]!)/(b[0]!-a[0]!));return a.slice(1).map((v,j)=>lerp(v,b[j+1]!,u));};
const activeScore = computed(() => ['live','pending','upcoming'].includes(data.value.state) ? data.value.featured : null);
const group = ref('');
const selectedTable = computed(() => data.value.tables.find(x=>x.key===group.value) ?? data.value.tables[0]);
const visibleMatches = computed(() => data.value.fixtures.slice(0, 3));
const moreMatches = ref(false);
const shownMatches = computed(() => moreMatches.value ? data.value.fixtures : visibleMatches.value);
const words:Record<string,[string,string]> = {
    home:['Home','ပင်မစာမျက်နှာ'], competitions:['Competitions','ပြိုင်ပွဲများ'], matches:['Matches','ပွဲစဉ်များ'], teams:['Teams','အသင်းများ'], history:['History','မှတ်တမ်း'], news:['News','ကြေညာချက်များ'],
    tagline:['Every team. Every match.','အသင်းတိုင်း၊ ပွဲစဉ်တိုင်း။'], center:['Match Center','ပွဲစဉ်စင်တာ'], scroll:['Scroll to enter the pitch','ကွင်းထဲသို့ ဝင်ရန် အောက်သို့ဆွဲပါ'],
    matchTitle:['The game, as it happens.','လက်ရှိ ပွဲစဉ်များ'], live:['LIVE','တိုက်ရိုက်'], upcoming:['Upcoming match','လာမည့်ပွဲစဉ်'], pending:['Awaiting official result','တရားဝင်ရလဒ် စောင့်ဆိုင်းဆဲ'],
    waiting:['Schedule not yet announced','ပွဲစဉ်ဇယား မထုတ်ပြန်ရသေးပါ'], completed:['Competition completed','ပြိုင်ပွဲပြီးဆုံးပါပြီ'], off:['Off-season','ပြိုင်ပွဲမရှိသေးပါ'], empty:['No published matches yet','ပွဲစဉ်များ မထုတ်ပြန်ရသေးပါ'],
    waitingNote:['Check here when the next fixture is published.','ပွဲစဉ်ဇယား ထုတ်ပြန်ပြီးပါက ဤနေရာတွင် ကြည့်ရှုနိုင်ပါသည်။'],
    offNote:['Explore the latest official results and season records.','နောက်ဆုံး တရားဝင်ရလဒ်နှင့် ပညာသင်နှစ်မှတ်တမ်းများကို ကြည့်ရှုနိုင်ပါသည်။'],
    emptyNote:['Upcoming matches and public announcements will appear here.','လာမည့်ပွဲစဉ်နှင့် အများပြည်သူဆိုင်ရာ ကြေညာချက်များကို ဤနေရာတွင် ဖော်ပြပါမည်။'],
    season:['Season','ပညာသင်နှစ်'], champion:['Champion','ပထမဆု'], provisional:['Provisional score','ယာယီရလဒ်'], official:['Official result','တရားဝင်ရလဒ်'], scheduled:['Scheduled','စီစဉ်ထားသည်'],
    awaiting_result:['Awaiting result','ရလဒ်စောင့်ဆိုင်းဆဲ'], finalized:['Official','အတည်ပြုပြီး'], results:['Fixtures & results','ပွဲစဉ်နှင့် ရလဒ်များ'], standings:['Standings','အဆင့်ဇယား'],
    group:['Group','အုပ်စု'], league:['League','အမှတ်ပေးပြိုင်ပွဲ'], team:['Team','အသင်း'], played:['P','ပွဲ'], gd:['GD','ဂိုးကွာ'], points:['PTS','ရမှတ်'],
    note:['Official finalized results only.','အတည်ပြုပြီးသောရလဒ်များကိုသာ တွက်ချက်ထားပါသည်။'], noTable:['No standings published yet.','အဆင့်ဇယား မရှိသေးပါ။'], noMatches:['No published fixtures.','ထုတ်ပြန်ထားသော ပွဲစဉ်မရှိပါ။'],
    noNews:['No public announcements yet.','အများပြည်သူဆိုင်ရာ ကြေညာချက် မရှိသေးပါ။'], update:['Updates every 10 seconds','၁၀ စက္ကန့်တစ်ကြိမ် မွမ်းမံသည်'], paused:['Refresh paused','မွမ်းမံမှု ရပ်ထားသည်'],
    pause:['Pause refresh','မွမ်းမံမှု ရပ်ရန်'], resume:['Resume refresh','ပြန်လည်မွမ်းမံရန်'], stale:['Unable to refresh. Showing last available score.','မွမ်းမံ၍မရပါ။ နောက်ဆုံးရရှိထားသောရလဒ်ကို ဖော်ပြထားပါသည်။'],
    updated:['Last updated','နောက်ဆုံးမွမ်းမံချိန်'], more:['All matches','ပွဲစဉ်အားလုံး'], fewer:['Show fewer','အနည်းငယ်သာ ပြရန်'], archive:['Latest season record','နောက်ဆုံးပညာသင်နှစ် မှတ်တမ်း'],
    explore:['Explore competitions','ပြိုင်ပွဲများကို ကြည့်ရန်'], publicTeams:['Published teams and players','ထုတ်ပြန်ထားသော အသင်းနှင့် ကစားသမားများ'], noSeason:['UCSH Football','UCSH ဘောလုံး'],
};
const tr=(k:string)=>words[k]?.[locale.value==='my'?1:0] ?? k;
const label=(key:string)=>key==='league'?tr('league'):tr('group')+' '+String.fromCharCode(65+Number(key.split(':')[1]??0));
const initials=(name:string)=>name.trim().split(/\s+/).slice(0,2).map(s=>Array.from(s)[0]).join('').toUpperCase();
const date=(m:Match)=>m.kickoff ? new Intl.DateTimeFormat('en-GB',{day:'numeric',month:'short',timeZone:'UTC'}).format(new Date(m.kickoff.slice(0,10)+'T00:00:00Z')) : '';
const time=(m:Match)=>m.kickoff?.slice(11,16) ?? '—';
const score=(m:Match)=>m.score ? m.score.join(' : ') : 'VS';
const clockNow=ref(Date.now());
let clockOffset=0;
let countdownTimer:ReturnType<typeof setInterval>|undefined;
const kickoffMs=computed(()=>data.value.state==='upcoming'&&activeScore.value?.status==='scheduled'&&activeScore.value.kickoff_iso ? Date.parse(activeScore.value.kickoff_iso) : NaN);
const remainingSeconds=computed(()=>Number.isFinite(kickoffMs.value)?Math.max(0,Math.ceil((kickoffMs.value-clockNow.value)/1000)):null);
const countdownParts=computed(()=>{const n=remainingSeconds.value;if(n===null)return null;return {days:Math.floor(n/86400),clock:[Math.floor(n/3600)%24,Math.floor(n/60)%60,n%60].map(v=>String(v).padStart(2,'0')).join(':')};});
const scheduledLive=computed(()=>data.value.state==='upcoming'&&remainingSeconds.value===0); const displayState=computed(()=>scheduledLive.value?'live':data.value.state);
const startsIn= computed(()=>locale.value==='my'?'ပွဲစရန်':'Starts in');
const scoreNotPosted=computed(()=>locale.value==='my'?'ရလဒ် မထုတ်ပြန်ရသေးပါ':'Score not posted'); const kickoffReached=computed(()=>locale.value==='my'?'ပွဲစချိန် ရောက်ပါပြီ':'Scheduled kickoff reached');
const dayLabel=(n:number)=>locale.value==='my'?`${n} ရက်`:`${n} ${n===1?'day':'days'}`;
const heroCountdown=computed(()=>countdownParts.value&&remainingSeconds.value!==0?`${countdownParts.value.days>0?(locale.value==='my'?dayLabel(countdownParts.value.days):countdownParts.value.days+'d')+' ':''}${countdownParts.value.clock}`:'');
function stopCountdown(){if(countdownTimer){clearInterval(countdownTimer);countdownTimer=undefined;}}
function tickCountdown(){clockNow.value=Date.now()+clockOffset;if(remainingSeconds.value===0)stopCountdown();}
function syncClock(){const server=Date.parse(data.value.server_now??'');clockOffset=Number.isFinite(server)?server-Date.now():0;tickCountdown();}
function scheduleCountdown(){stopCountdown();tickCountdown();if(!document.hidden&&(remainingSeconds.value??0)>0)countdownTimer=setInterval(tickCountdown,1000);}
watch(()=>data.value.server_now,()=>{syncClock();scheduleCountdown();});
watch(kickoffMs,scheduleCountdown);
const cardStatus = computed(()=>tr(displayState.value)); const isFeaturedScheduledLive=(m:Match)=>scheduledLive.value&&m.id===activeScore.value?.id; const publicMatchStatus=(m:Match)=>isFeaturedScheduledLive(m)?tr('live'):tr(m.status); const publicMatchScore=(m:Match)=>m.score?score(m):isFeaturedScheduledLive(m)||['live','awaiting_result'].includes(m.status)?'— : —':'VS';
let timer:ReturnType<typeof setInterval>|undefined;
let abort:AbortController|undefined;
let frame=0; let targetProgress=0; let previousFrame=0;
let motionQuery:MediaQueryList|undefined;
function measure(){
    headerHeight.value=document.querySelector('.home-nav')?.getBoundingClientRect().height??67;
    sceneHeight.value=Math.max(440,window.innerHeight-headerHeight.value);
    travel.value=Math.min(2200,Math.max(1150,Math.round(sceneHeight.value*(window.innerWidth<=760?1.8:2.2)))); settleDistance.value=window.innerWidth<=760?Math.min(320,Math.round(sceneHeight.value*.43)):140;
}
function animateProgress(now:number){
    frame=0;
    const dt=previousFrame?Math.min(50,now-previousFrame):16.7;
    previousFrame=now;
    const difference=targetProgress-progress.value;
    if(Math.abs(difference)<.003){progress.value=targetProgress;previousFrame=0;return;}
    progress.value+=difference*(1-Math.exp(-dt/(progress.value>=.78||targetProgress>=.78?185:110)));
    frame=requestAnimationFrame(animateProgress);
}
function updateMotion(immediate=false){
    if(!journey.value) return;
    const offset=headerHeight.value-journey.value.getBoundingClientRect().top;
    scrollOffset.value=Math.max(0,offset);
    targetProgress=reduced.value?revealEnd:Math.min(revealEnd,scrollOffset.value/travel.value);
    if(immediate||reduced.value||scrollOffset.value>=fullTravel.value+settleDistance.value){
        if(frame)cancelAnimationFrame(frame);frame=0;previousFrame=0;progress.value=targetProgress;return;
    }
    if(!frame)frame=requestAnimationFrame(animateProgress);
}
function scroll(){updateMotion();}
function resize(){measure();updateMotion(true);}
function motionChanged(){reduced.value=!!motionQuery?.matches;measure();updateMotion(true);}
function jumpToMatch(){if(!journey.value)return;if(reduced.value){document.getElementById('match-center')?.scrollIntoView({block:'start'});return;}const top=window.scrollY+journey.value.getBoundingClientRect().top-headerHeight.value+fullTravel.value;window.scrollTo({top:Math.max(0,top),behavior:'instant'});updateMotion(true);}
const tunnelStyle=computed(()=>{const [x,y,s]=points([[0,0,0,1],[.12,-14,-5,1.17],[.29,-56.9,-38.5,1.82],[.44,-95,-51,2.25],[.60,-129,-60,2.6],[1,-129,-60,2.6]]);return {transform:`translate3d(${x}%,${y}%,0) scale(${s})`,visibility:progress.value>=.60?'hidden' as const:'visible' as const};});
const fieldStyle=computed(()=>{const [x,y,s]=points([[0,28.4,11.3,.77],[.12,20,8,.83],[.29,5.2,1.5,.98],[.44,0,0,1],[.60,0,0,1],[.70,-1.2,1,1.025],[.77,0,0,1],[1,0,0,1]]);return {transform:`translate3d(${x}%,${y}%,0) scale(${s})`};});
const heroStyle=computed(()=>({opacity:reduced.value?1:1-phase(.06,.29),transform:reduced.value?'none':`translateX(${-phase(.06,.29)*54}px)`}));
const cueStyle=computed(()=>({opacity:reduced.value?1:1-phase(.76,.86)}));
const matchStyle=computed(()=>reduced.value?{}:{transform:`translate3d(0,${-Math.max(0,fullTravel.value+settleDistance.value-scrollOffset.value)}px,0)`,opacity:phase(.78,.98)});
const revealReady=computed(()=>reduced.value||progress.value>=.78);
const heroReady=computed(()=>reduced.value||progress.value<.29);
async function refresh(){
    if(document.hidden||paused.value||abort||!navigator.onLine)return;
    abort=new AbortController();
    try{
        const response=await fetch('/match-center/feed',{headers:{Accept:'application/json'},cache:'no-store',signal:abort.signal});
        if(!response.ok)throw new Error('refresh');
        data.value=await response.json() as Center; failed.value=false;
    }catch(e){if(!(e instanceof DOMException && e.name==='AbortError'))failed.value=true;}
    finally{abort=undefined;}
}
function schedule(){if(timer)clearInterval(timer);timer=undefined;if(displayState.value==='live'&&!paused.value&&!document.hidden)timer=setInterval(()=>void refresh(),10000);}
function visibility(){schedule();scheduleCountdown();if(!document.hidden&&displayState.value==='live')void refresh();}
function offline(){failed.value=true;}
function online(){if(displayState.value==='live')void refresh();}
function togglePause(){paused.value=!paused.value;schedule();if(!paused.value)void refresh();}
watch(displayState,(state,previous)=>{schedule();if(state==='live'&&previous!=='live')void refresh();});
onMounted(()=>{const savedScroll=sessionStorage.getItem('ucsh-home-scroll');if(savedScroll!==null){sessionStorage.removeItem('ucsh-home-scroll');requestAnimationFrame(()=>{window.scrollTo({top:Number(savedScroll)||0,behavior:'instant'});updateMotion(true);});}syncClock();scheduleCountdown();motionQuery=matchMedia('(prefers-reduced-motion: reduce)');motionChanged();motionQuery.addEventListener('change',motionChanged);window.addEventListener('scroll',scroll,{passive:true});window.addEventListener('resize',resize);document.addEventListener('visibilitychange',visibility);window.addEventListener('offline',offline);window.addEventListener('online',online);schedule();});
onUnmounted(()=>{stopCountdown();if(timer)clearInterval(timer);abort?.abort();cancelAnimationFrame(frame);motionQuery?.removeEventListener('change',motionChanged);window.removeEventListener('scroll',scroll);window.removeEventListener('resize',resize);document.removeEventListener('visibilitychange',visibility);window.removeEventListener('offline',offline);window.removeEventListener('online',online);});
</script>

<template>
    <Head :title="t('home')" />
    <main class="public-home" :class="{'theme-day':homeTheme==='light','language-my':locale==='my'}">
        <header class="home-nav">
            <div class="home-frame nav-inner">
                <Link href="/" class="home-brand">UCSH FOOTBALL</Link>
                <nav :class="{open:menu}" :aria-label="tr('home')">
                    <Link href="/" aria-current="page">{{ tr('home') }}</Link><a href="/competitions">{{ tr('competitions') }}</a>
                    <a href="/matches">{{ tr('matches') }}</a><Link href="/teams">{{ tr('teams') }}</Link>
                    <a href="/history" @click="menu=false">{{ tr('history') }}</a><a href="/news" @click="menu=false">{{ tr('news') }}</a><Link class="menu-signin" :href="user?'/dashboard':'/login'">{{ user?t('dashboard'):t('sign_in') }}</Link>
                </nav>
                <div class="nav-actions">
                    <button type="button" class="nav-button" :aria-label="locale==='my'?'English':'မြန်မာ'" @click="setHomeLocale" :disabled="preferenceBusy">{{ locale==='my'?'EN':'MY' }}</button>
                    <button type="button" class="nav-button" :aria-label="homeTheme==='dark'?t('light'):t('dark')" @click="setHomeTheme" :disabled="preferenceBusy">{{ homeTheme==='dark'?'☀':'◐' }}</button>
                    <Link :href="user?'/dashboard':'/login'" class="nav-button signin">{{ user?t('dashboard'):t('sign_in') }}</Link>
                    <button type="button" class="nav-button menu-toggle" aria-label="Menu" :aria-expanded="menu" @click="menu=!menu">☰</button>
                </div>
            </div>
            <p v-if="preferenceError" class="preference-error" role="alert">{{ locale==='my'?'အပြင်အဆင် မသိမ်းနိုင်ပါ။ ထပ်မံစမ်းကြည့်ပါ။':'Could not save preference. Try again.' }}</p>
        </header>

        <section ref="journey" class="journey" :style="sceneStyle" :class="{'reduced':reduced}">
            <div class="backdrop" aria-hidden="true">
                <div class="camera-world">
                    <div class="pitch-layer" :style="fieldStyle">
                        <img ref="pitch" src="/images/football-pitch-reference.webp" class="pitch night-layer" alt="" fetchpriority="high" />
                        <img src="/images/football-pitch-morning.webp" class="pitch day-layer" alt="" fetchpriority="high" />
                    </div>
                    <div class="tunnel" :style="tunnelStyle">
                        <img src="/images/football-tunnel-foreground.webp" class="tunnel-art night-layer" alt="" fetchpriority="high" />
                        <img src="/images/football-tunnel-morning-foreground.webp" class="tunnel-art day-layer" alt="" fetchpriority="high" />
                    </div>
                </div>
            </div>
            <div class="entrance-track">
            <section ref="hero" class="home-frame hero">
                <div class="hero-content" :style="heroStyle" :inert="!heroReady">
                    <p class="eyebrow">UCSH / {{ data.season ? tr('season')+' '+data.season : tr('noSeason') }}</p>
                    <h1 v-if="locale==='en'"><span>HERE THE</span><span>GAME</span><em>BEGINS.</em></h1>
                    <h1 v-else class="my-title">ဘောလုံးပွဲများ <em>ဒီနေရာမှ စတင်သည်။</em></h1>
                    <p class="tagline">{{ tr('tagline') }}</p>
                    <a href="#match-center" class="hero-card" @click.prevent="jumpToMatch">
                        <div class="hero-card-top"><span>{{ cardStatus }}</span><small v-if="activeScore" class="hero-kickoff"><span>{{ date(activeScore) }} · {{ time(activeScore) }}</span><b v-if="heroCountdown" class="hero-countdown" role="timer" :aria-label="startsIn+' '+heroCountdown">{{ startsIn }} · {{ heroCountdown }}</b></small></div>
                        <div v-if="activeScore" class="hero-card-teams"><strong>{{ activeScore.home }}</strong><b>{{ publicMatchScore(activeScore) }}</b><strong>{{ activeScore.away }}</strong></div>
                        <strong v-else>{{ data.competition?.name ?? tr('center') }} <span aria-hidden="true">↗</span></strong>
                    </a>
                    </div>
                <a class="scroll-cue" href="#match-center" :style="cueStyle" :inert="!reduced && progress>.86" @click.prevent="jumpToMatch">↓ &nbsp; {{ tr('scroll') }}</a>
            </section>
            </div>
            <section id="match-center" class="home-frame match-zone" :style="matchStyle" :inert="!revealReady" :class="{'is-revealed':revealReady}">
                <div class="sectionhead">
                    <div><h2 class="eyebrow">UCSH FOOTBALL / {{ tr('center') }}</h2></div>
                    <p>{{ data.season ?? data.history ?? '' }}</p>
                </div>
                <section class="scoreboard" aria-label="Match center" :style="reduced?{}:{opacity:phase(.80,1.14),transform:'translateY('+((1-phase(.80,1.14))*10)+'px)'}">
                    <template v-if="activeScore">
                        <div class="scorehead">
                            <span>{{ activeScore.competition }} · {{ activeScore.phase }}</span><span class="status-badge" :class="{live:displayState==='live'}">{{ cardStatus }}</span><span>{{ activeScore.venue ?? '' }}</span>
                        </div>
                        <div class="score-grid">
                            <div class="side"><span class="team-mark">{{ initials(activeScore.home) }}</span><strong>{{ activeScore.home }}</strong></div>
                            <div class="score-circle">
                                <template v-if="countdownParts && !scheduledLive">
                                    <div class="match-countdown" role="timer" :aria-label="startsIn+' '+heroCountdown">
                                        <small class="countdown-label">{{ startsIn }}</small>
                                        <strong v-if="countdownParts.days>0" class="countdown-days">{{ dayLabel(countdownParts.days) }}</strong>
                                        <strong class="countdown-clock">{{ countdownParts.clock }}</strong>
                                    </div>
                                    <small class="countdown-kickoff">{{ date(activeScore) }} · {{ time(activeScore) }}</small>
                                </template>
                                <template v-else>
                                    <div class="score" :class="{compact:!activeScore.score, wide:!!activeScore.score && score(activeScore).length>5}">{{ activeScore.score?score(activeScore):displayState==='live'||data.state==='pending'?'— : —':time(activeScore) }}</div>
                                    <small>{{ displayState==='live'&&!activeScore.score||data.state==='pending'&&!activeScore.score?scoreNotPosted:data.state==='upcoming'?date(activeScore):tr('provisional') }}</small>
                                </template>
                            </div>
                            <div class="side away"><span class="team-mark">{{ initials(activeScore.away) }}</span><strong>{{ activeScore.away }}</strong></div>
                        </div>
                        <div class="scorefoot">
                            <span v-if="scheduledLive" role="status">{{ kickoffReached }} · {{ scoreNotPosted }}<template v-if="failed"> · {{ tr('stale') }}</template></span><span v-else-if="data.state==='live'" role="status">{{ failed?tr('stale'):paused?tr('paused'):tr('update') }} · {{ tr('updated') }} {{ data.updated }}</span>
                            <span v-else>{{ data.state==='pending'?tr('pending'):date(activeScore)+' · '+time(activeScore) }}</span>
                            <button v-if="displayState==='live'" class="text-button" type="button" @click="togglePause">{{ paused?tr('resume'):tr('pause') }}</button>
                        </div>
                    </template>
                    <div v-else class="no-match"><p class="eyebrow">{{ data.competition?.name ?? tr('center') }}</p><h3>{{ cardStatus }}</h3><p>{{ data.state==='waiting'?tr('waitingNote'):data.state==='empty'?tr('emptyNote'):tr('offNote') }}</p><p v-if="data.champion"><b>{{ tr('champion') }}:</b> {{ data.champion }}</p></div>
                </section>
                <div class="panels" :style="reduced?{}:{opacity:phase(1.00,1.35),transform:'translateY('+((1-phase(1.00,1.35))*15)+'px)'}">
                    <section id="matches" class="glass-panel">
                        <div class="panel-head"><h3>{{ tr('results') }}</h3><button v-if="data.fixtures.length>3" type="button" class="text-button" @click="moreMatches=!moreMatches">{{ moreMatches?tr('fewer'):tr('more') }} ↗</button></div>
                        <div v-for="m in shownMatches" :key="m.id" class="fixture-row"><div class="match-date"><b>{{ m.status==='live'||isFeaturedScheduledLive(m)?tr('live'):date(m) }}</b><small>{{ time(m) }}</small></div><strong>{{ m.home }}</strong><b class="fixture-score">{{ publicMatchScore(m) }}</b><strong>{{ m.away }}</strong><small class="match-state">{{ publicMatchStatus(m) }}</small></div>
                        <p v-if="!shownMatches.length" class="empty">{{ tr('noMatches') }}</p>
                    </section>
                    <section id="standings" class="glass-panel">
                        <div class="panel-head"><h3>{{ tr('standings') }}</h3><select v-if="data.tables.length>1" v-model="group" :aria-label="tr('group')"><option value="">{{ label(data.tables[0]!.key) }}</option><option v-for="a in data.tables.slice(1)" :key="a.key" :value="a.key">{{ label(a.key) }}</option></select><span v-else-if="selectedTable" class="group-chip">{{ label(selectedTable.key) }}</span></div>
                        <table v-if="selectedTable"><thead><tr><th>#</th><th>{{ tr('team') }}</th><th>{{ tr('played') }}</th><th>{{ tr('gd') }}</th><th>{{ tr('points') }}</th></tr></thead><tbody><tr v-for="row in selectedTable.rows" :key="row.name" :class="{leader:row.rank===1}"><td>{{ row.rank??'–' }}</td><td>{{ row.name }}</td><td>{{ row.p }}</td><td>{{ row.gd>0?'+'+row.gd:row.gd }}</td><td>{{ row.pts }}</td></tr></tbody></table>
                        <p v-else class="empty">{{ tr('noTable') }}</p><small class="table-note">{{ tr('note') }}</small>
                    </section>
                </div>
            </section>
        </section>
        <section class="home-after"><div class="home-frame after-grid">
            <section id="news"><h2>{{ tr('news') }}</h2><p v-if="!data.news.length">{{ tr('noNews') }}</p><article v-for="a in data.news" :key="a.id" class="news-item"><time>{{ a.date }}</time><h3><Link :href="'/news/'+a.id">{{ a.title }}</Link></h3><p>{{ a.body }}</p></article><Link href="/news" class="explore-link">{{ tr('news') }} <span>→</span></Link></section>
            <section id="history"><h2>{{ tr('history') }}</h2><p v-if="data.history">{{ tr('archive') }}: {{ data.history }}</p><Link href="/history" class="explore-link">{{ tr('explore') }} <span>↗</span></Link><Link href="/teams" class="explore-link">{{ tr('publicTeams') }} <span>↗</span></Link></section>
        </div></section>
        <footer class="home-footer"><div class="home-frame">UCSH FOOTBALL <span>{{ tr('tagline') }}</span></div></footer>
    </main>
</template>

<style scoped>
.public-home{--nav:#0d251e;--mint:#8ed3a5;--paper:#f4f6ef;--ink:#162b22;--line:#d5ded4;--panel:#fff;font-family:"Segoe UI","Myanmar Text",sans-serif;color:#eef6ed;background:var(--nav);font-size:15px;line-height:1.5}
:global(.dark) .public-home{--paper:#14231c;--ink:#eff6e9;--line:#365043;--panel:#1d3025}
.public-home a{text-decoration:none;color:inherit}.public-home button,.public-home select{font:inherit;cursor:pointer}.public-home :is(a,button,select):focus-visible{outline:3px solid var(--mint);outline-offset:4px}.home-frame{max-width:1600px;margin:0 auto;padding-inline:5.1%}.home-nav{position:sticky;top:0;z-index:30;background:#0d251e;border-bottom:1px solid #628a7355}.nav-inner{display:flex;align-items:center;justify-content:space-between;gap:24px;min-height:67px}.home-brand{font-family:"Arial Narrow","Segoe UI",sans-serif;font-weight:900;font-style:italic;font-size:23px;white-space:nowrap;letter-spacing:-.8px;transform:scaleX(.82);transform-origin:left}.nav-inner nav{display:flex;align-items:center;gap:24px;white-space:nowrap;font-size:14px}.nav-inner nav a:hover{color:var(--mint)}.nav-actions{display:flex;gap:8px;align-items:center}.nav-button{background:#17372a;color:#e8f2e9;border:1px solid #537c646b;border-radius:6px;padding:8px 13px;white-space:nowrap;min-height:35px;font-size:13px;font-weight:600}.nav-button.signin{background:var(--mint);color:#102b22;border-color:var(--mint);padding-inline:18px}.menu-toggle{display:none}
.journey{position:relative;isolation:isolate;overflow:clip;background:#102c22}.backdrop{position:sticky;top:67px;height:calc(100svh - 67px);margin-bottom:calc(-100svh + 67px);z-index:-1;overflow:hidden}.backdrop img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center;transform-origin:66% 58%;will-change:transform,opacity}.tunnel-shade,.pitch-shade{position:absolute;inset:0}.tunnel-shade{background:linear-gradient(90deg,#03150da8 0%,#06170c29 42%,transparent 68%)}.pitch-shade{background:linear-gradient(180deg,#041a21a0,transparent 50%,#081d1340)}.hero{position:relative;min-height:calc(100svh - 67px);display:flex;align-items:center;padding-top:40px;padding-bottom:30px}.hero-content{width:min(100%,405px)}.eyebrow{font-size:13px;font-weight:700;letter-spacing:.25px;color:#a9d6b7;text-transform:uppercase;margin:0}.hero h1{font-family:"Arial Narrow","Segoe UI",sans-serif;font-size:clamp(58px,7.2vw,106px);line-height:.95;font-weight:900;font-style:italic;letter-spacing:-.5px;transform:scaleX(.68);transform-origin:left;width:max-content;margin:32px 0 4px;color:#f5faf4}.hero h1 span,.hero h1 em{display:block;white-space:nowrap}.hero h1 em{color:var(--mint);font-style:inherit}.hero h1.my-title{font-family:"Myanmar Text",sans-serif;transform:none;width:auto;font-size:clamp(36px,5vw,64px);line-height:1.45;font-style:normal}.hero h1.my-title em{white-space:normal}.tagline{font-size:22px;font-weight:700;margin:0 0 25px}.hero-card{display:block;background:#102d24d9;border:1px solid #96c5a990;border-radius:11px;padding:13px 18px;width:100%;max-width:400px}.hero-card-top{display:flex;justify-content:space-between;gap:10px;color:#b0dcc0;font-size:12px;margin-bottom:11px;font-weight:700}.hero-card-top small{font-weight:400;color:#e0eee1}.hero-card-teams{display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);align-items:center;gap:10px}.hero-card strong{font-size:20px;line-height:1.25;overflow-wrap:anywhere}.hero-card-teams strong:last-child{text-align:right}.hero-card-teams b{color:var(--mint);font-size:15px;white-space:nowrap}.scroll-cue{display:inline-flex;margin-top:20px;font-weight:650;font-size:12px;text-transform:uppercase;color:#d8e9dc}.approach{height:clamp(120px,30vh,270px)}.match-zone{position:relative;min-height:calc(100svh - 67px);padding-top:26px;padding-bottom:30px;scroll-margin-top:67px}.sectionhead{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:18px}.sectionhead h2{font-family:"Arial Narrow","Segoe UI",sans-serif;font-style:italic;font-weight:900;font-size:clamp(25px,3.05vw,42px);line-height:1.12;letter-spacing:-.5px;margin:5px 0 0;text-transform:uppercase;transform:scaleX(.82);transform-origin:left}.sectionhead>p{font-weight:700;text-transform:uppercase;color:#c7e2d6;font-size:12px;text-align:right}.scoreboard,.glass-panel{border:1px solid #a8d4b38c;background:#08251cd1;border-radius:15px;padding:15px 23px;min-width:0}.scoreboard{min-height:210px}.scorehead,.scorefoot{display:flex;align-items:center;justify-content:space-between;gap:12px;color:#bfdac9;font-size:12px;flex-wrap:wrap}.scorehead{position:relative;font-weight:650;text-transform:uppercase}.scorehead>span:first-child,.scorehead>span:last-child{max-width:39%;overflow-wrap:anywhere}.status-badge{color:#c8ead3;font-size:11px;background:#315942;border-radius:6px;padding:5px 12px;white-space:normal;text-align:center}.status-badge.live{position:absolute;left:50%;transform:translateX(-50%);top:0;background:var(--mint);color:#102b22;border-radius:30px;min-width:85px;z-index:1}.score-grid{display:grid;grid-template-columns:1fr minmax(155px,.65fr) 1fr;align-items:center;gap:16px;padding:7px 0 5px;text-align:center}.side{display:flex;align-items:center;justify-content:center;gap:clamp(12px,4vw,55px);min-width:0}.side.away{flex-direction:row-reverse}.side strong{font-family:"Arial Narrow","Segoe UI",sans-serif;font-size:clamp(20px,3vw,39px);line-height:1.15;font-weight:800;overflow-wrap:anywhere}.team-mark{display:grid;place-items:center;flex:none;width:60px;height:60px;background:#1d4a38;color:#a8dcb9;border:1px solid #93c6a784;border-radius:12px;font-size:23px;font-weight:800}.score-circle{height:164px;width:164px;border:1.5px solid #8fc8a8;display:flex;flex-direction:column;justify-self:center;justify-content:center;align-items:center;border-radius:50%;text-align:center}.score{font-family:"Arial Narrow","Segoe UI",sans-serif;font-size:63px;line-height:1.05;letter-spacing:-2px;font-weight:900;white-space:nowrap;font-variant-numeric:tabular-nums}.score.compact{font-size:39px}.score-circle small{font-size:11px;max-width:140px;line-height:1.25;margin-top:4px;color:#c5dfc9}.text-button{border:0;background:transparent;color:#aadcb9;font-size:12px;font-weight:700;padding:5px 0;white-space:normal;text-align:right}.panels{display:grid;grid-template-columns:1.13fr 1fr;gap:17px;margin-top:20px}.glass-panel{padding:17px 20px;background:#0d2a20c4;scroll-margin-top:84px}.panel-head{display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:10px}.panel-head h3{font-size:18px;font-weight:800;text-transform:uppercase;margin:0}.panel-head select,.group-chip{border:1px solid #8fbe9d77;background:#28553b;color:#e4f3e6;border-radius:5px;padding:4px 8px;font-size:11px}.fixture-row{display:grid;grid-template-columns:78px minmax(0,1fr) auto minmax(0,1fr) 64px;align-items:center;gap:10px;border-top:1px solid #adcab34f;padding:11px 0;text-align:center;font-size:14px}.fixture-row strong{overflow-wrap:anywhere}.match-date{text-align:left;font-size:11px;color:#b8d6c1}.match-date small{display:block}.fixture-score{display:inline-block;min-width:51px;background:#28553b;border-radius:6px;font-size:14px;padding:5px 8px;white-space:nowrap;color:#cfead4}.match-state{font-size:11px;color:#b9d5c0;overflow-wrap:anywhere}.glass-panel table{width:100%;border-collapse:collapse;text-align:left;font-variant-numeric:tabular-nums;font-size:13px}.glass-panel th,.glass-panel td{padding:7px 5px;overflow-wrap:anywhere}.glass-panel th{font-size:11px;color:#b8d6c2}.glass-panel td:nth-child(n+3),.glass-panel th:nth-child(n+3){text-align:right}.glass-panel tbody tr.leader{background:#447a4c62}.table-note{display:block;color:#c3d8c6;font-size:11px;margin-top:9px}.empty{margin:12px 0;color:#d5e7d6}.no-match{padding:16px 0}.no-match h3{font-size:clamp(25px,3.5vw,45px);font-weight:800;line-height:1.2;margin:6px 0}.no-match p{margin:8px 0;color:#d1e4d5}.home-after{background:var(--paper);color:var(--ink);padding-block:40px}.after-grid{display:grid;grid-template-columns:1.2fr 1fr;gap:32px}.after-grid section{scroll-margin-top:84px;min-width:0}.after-grid h2{font-size:27px;font-weight:800;margin-bottom:14px}.news-item{border-top:1px solid var(--line);padding:12px 0;overflow-wrap:anywhere}.news-item h3{font-size:17px;font-weight:700}.news-item p{white-space:pre-line}.news-item time{font-size:12px;opacity:.8}.explore-link{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-top:10px;background:var(--panel);border:1px solid var(--line);border-radius:7px;padding:15px;font-weight:650}.home-footer{background:var(--paper);color:var(--ink);border-top:1px solid var(--line);padding:18px 0;font-size:12px}.home-footer .home-frame{display:flex;justify-content:space-between;gap:12px}
:global(html[lang=my]) .sectionhead h2{font-family:"Myanmar Text",sans-serif;font-style:normal;transform:none;line-height:1.5;font-size:clamp(24px,3vw,34px)}:global(html[lang=my]) .side strong{font-family:"Myanmar Text",sans-serif;line-height:1.5}
@media(max-width:1150px){.nav-inner{gap:8px}.nav-inner nav{display:none;position:absolute;inset:100% 0 auto;padding:12px 5%;background:#0d251e;flex-wrap:wrap;gap:19px}.nav-inner nav.open{display:flex}.menu-toggle{display:block}.fixture-row{grid-template-columns:65px minmax(0,1fr) auto minmax(0,1fr);gap:5px}.match-state{grid-column:2/-1;text-align:right}.panels{grid-template-columns:1.1fr 1fr}}
@media(max-width:760px){.nav-inner{min-height:58px}.home-brand{font-size:18px;transform:scaleX(.85)}.nav-actions{gap:4px}.nav-button{padding:6px 9px;font-size:12px}.nav-button.signin{padding-inline:10px}.backdrop{top:58px;height:calc(100svh - 58px);margin-bottom:calc(-100svh + 58px)}.backdrop .tunnel{object-position:62% center}.hero{min-height:calc(100svh - 58px);padding-block:32px}.hero h1{font-size:clamp(55px,15vw,79px);margin-top:24px}.hero-content{width:100%;max-width:350px}.tagline{font-size:16px;margin-bottom:22px}.hero-card strong{font-size:17px}.approach{height:120px}.match-zone{scroll-margin-top:58px;padding-top:22px}.sectionhead{align-items:flex-start;flex-direction:column;gap:7px}.sectionhead>p{text-align:left}.scoreboard,.glass-panel{padding:14px;border-radius:11px}.scorehead{font-size:10px;gap:7px}.scorehead>span:first-child,.scorehead>span:last-child{max-width:none}.status-badge.live{position:static;transform:none;min-width:0}.score-grid{grid-template-columns:minmax(0,1fr) 96px minmax(0,1fr);gap:5px;padding-top:16px}.score-circle{width:96px;height:96px}.score{font-size:28px;letter-spacing:-.7px}.score.compact{font-size:25px}.score-circle small{font-size:9px;max-width:85px}.side,.side.away{flex-direction:column;gap:7px}.side strong{font-size:15px}.team-mark{width:40px;height:40px;font-size:16px;border-radius:7px}.scorefoot{font-size:10px;margin-top:10px}.panels{grid-template-columns:1fr;gap:13px;margin-top:13px}.panel-head h3{font-size:15px}.fixture-row{grid-template-columns:56px minmax(0,1fr) auto minmax(0,1fr);gap:5px;font-size:12px}.fixture-score{min-width:32px;font-size:12px;padding:4px 5px}.after-grid{grid-template-columns:1fr;gap:22px}.home-after{padding-block:30px}.home-footer .home-frame{flex-wrap:wrap}}
@media(max-width:360px){.home-brand{font-size:15px}.nav-button{padding:5px 7px}.score-grid{grid-template-columns:minmax(0,1fr) 83px minmax(0,1fr)}.score-circle{width:83px;height:83px}.score{font-size:25px}.side strong{font-size:14px}}
@media(prefers-reduced-motion:reduce){.approach{display:none}.backdrop{position:absolute;height:100%;margin:0;top:0}.backdrop .tunnel{object-fit:cover;object-position:center}.match-zone{background:linear-gradient(#06271aa0,#06271aaf),url('/images/football-pitch.webp') center/cover}}
/* Match the approved video framing at desktop aspect ratios. */
@media(min-width:761px){.backdrop .pitch{top:-100px;height:calc(100% + 100px);object-position:center bottom}.hero h1{transform:scaleX(.62)}.sectionhead h2{transform:scaleX(.65);font-size:clamp(25px,2.8vw,39px)}.scoreboard:has(.score-grid){position:relative;padding-block:14px 10px}.scoreboard:has(.score-grid) .scorehead{position:absolute;top:14px;left:23px;right:23px}.scoreboard:has(.score-grid) .score-grid{padding:4px 0 2px}.scoreboard:has(.score-grid) .score-circle{height:168px;width:168px}.scoreboard:has(.score-grid) .scorefoot{margin-top:2px}.scoreboard:has(.score-grid) .status-badge:not(.live){position:absolute;top:0;left:50%;transform:translateX(-50%);max-width:150px}}
.score.wide{font-size:36px}@media(max-width:760px){.score.wide{font-size:19px}}
.nav-inner nav .menu-signin{display:none}@media(max-width:360px){.nav-actions .signin{display:none}.nav-inner nav .menu-signin{display:inline-flex}.home-brand{transform:none}.nav-inner{padding-inline:4%}}
@media(max-width:430px){.language-my .nav-actions .signin{display:none}.language-my .nav-inner nav .menu-signin{display:inline-flex}}
/* Approved V3 motion: pin the scene, physically pass the foreground, then reveal live DOM in place. */
.journey{overflow:clip;--scene-height:653px;--travel:980px;--header-height:67px}
.backdrop{top:var(--header-height);height:var(--scene-height);margin-bottom:calc(-1 * var(--scene-height));background:#041d26;overflow:hidden}
.camera-world{position:absolute;width:max(100%,calc(var(--scene-height)*1.960184));aspect-ratio:1280/653;left:50%;top:50%;transform:translate(-50%,-50%);isolation:isolate;background:#041d26}
.camera-world .pitch-layer,.camera-world .tunnel{position:absolute;inset:0;width:100%;height:100%;transform-origin:0 0;will-change:transform;object-fit:fill}
.camera-world .pitch-layer::before{content:"";position:absolute;left:0;right:0;bottom:100%;height:16%;background:url('/images/football-pitch-reference.webp') center top/100% 625%;transform:scaleY(-1)}
.camera-world .pitch{position:absolute;inset:0;width:100%;height:100%;object-fit:fill}
.camera-world .tunnel{z-index:2}
.entrance-track{height:calc(var(--scene-height) + var(--travel) + var(--settle-distance))}
.entrance-track .hero{position:sticky;top:var(--header-height);height:var(--scene-height);min-height:var(--scene-height);align-items:flex-start;padding-top:clamp(28px,calc(var(--scene-height)*.118),95px);padding-bottom:60px;justify-content:flex-start;z-index:2}
.hero-content{will-change:opacity,transform}
.hero-card{margin-top:0}.hero h1{line-height:.97}
.scroll-cue{position:absolute;left:5.1%;bottom:18px;margin:0;min-height:41px;padding:12px 20px;border-radius:28px;background:#0c251fe8;width:min(292px,75%);justify-content:flex-start;align-items:center}

.match-zone{margin-top:calc(-1 * var(--scene-height));min-height:var(--scene-height);scroll-margin-top:var(--header-height);position:relative;z-index:3;visibility:hidden;will-change:transform,opacity;padding-top:26px}
.match-zone.is-revealed{visibility:visible}
.sectionhead{margin-bottom:14px}
@media(min-width:761px){
  .home-brand{font-size:24px;transform:scaleX(.72)}
  .nav-inner nav{gap:32px;font-weight:400}.nav-button{min-height:34px;padding:7px 11px}
  .hero-content{margin-left:5px}.hero h1{font-size:clamp(65px,7.5vw,106px);margin-top:32px;transform:scaleX(.60)}
  .hero-card{min-height:89px}.hero-card strong{font-family:"Arial Narrow","Segoe UI",sans-serif;font-weight:800;font-size:24px}.hero-card-teams strong:first-child{transform:scaleX(.84);transform-origin:left}.hero-card-teams strong:last-child{transform:scaleX(.84);transform-origin:right}
  .scoreboard:has(.score-grid){min-height:209px;padding:12px 24px}
  .scoreboard:has(.score-grid) .score-grid{padding:8px 0 2px;min-height:184px}.scoreboard:has(.score-grid) .scorefoot{position:absolute;bottom:9px;left:24px;right:24px;margin:0}
  .scoreboard:has(.score-grid) .scorehead{top:14px}.score-circle{width:174px!important;height:174px!important}
  .side strong{font-size:clamp(23px,3.2vw,42px);transform:scaleX(.85)}.score{font-size:66px;transform:scaleX(.84);letter-spacing:0}.score.wide{font-size:39px}
  .panels{margin-top:21px}.glass-panel{min-height:242px;padding:17px 20px;background:#0b2a1cbb}
  .fixture-row{min-height:54px}.panel-head h3{font-size:20px;font-weight:700}.scoreboard{background:#08251cc7}
}
@media(max-width:760px){.entrance-track .hero{padding-top:clamp(30px,9vh,70px)}.hero h1{line-height:.95}.hero-content{max-width:350px}.camera-world .tunnel{object-position:center}.scroll-cue{bottom:14px;font-size:11px}.match-zone{padding-top:22px}}
.reduced .backdrop{display:none}.reduced .entrance-track{height:auto}.reduced .hero{position:relative;top:auto;background:linear-gradient(90deg,#041b1455,transparent),url('/images/football-tunnel.webp') center/cover}.reduced .match-zone{transform:none!important;margin-top:0;visibility:visible;background:linear-gradient(#06271a8a,#06271aa0),url('/images/football-pitch-reference.webp') center/cover}
@media(min-width:761px){.sectionhead h2{transform:scaleX(.62)}.hero h1{margin-bottom:0}}
@media(max-height:630px) and (min-width:761px){.entrance-track .hero{padding-top:24px}.hero h1{font-size:clamp(48px,13.5vh,89px);margin-top:15px}.hero .tagline{font-size:17px;margin-bottom:15px}.hero-card{min-height:65px;padding:9px 15px}.hero-card strong{font-size:19px}.scroll-cue{bottom:10px}}
@media(max-width:760px) and (max-height:700px){.entrance-track .hero{padding-top:25px}.hero h1{font-size:clamp(46px,12.3vw,67px);margin-top:15px}.hero .tagline{margin-bottom:14px}.scroll-cue{bottom:8px}}
/* Owner requested one quiet match-center title and a real upcoming kickoff countdown. */
.sectionhead h2.eyebrow{font:700 13px/1.5 "Segoe UI","Myanmar Text",sans-serif;text-transform:uppercase;letter-spacing:.25px;transform:none;color:#a9d6b7;margin:0;text-shadow:0 1px 5px #061d20}
:global(html[lang=my]) .sectionhead h2.eyebrow{font-family:"Myanmar Text","Segoe UI",sans-serif;font-size:13px;line-height:1.6;letter-spacing:0;transform:none}
.hero-card-top{align-items:flex-start}.hero-kickoff{display:flex;flex-direction:column;align-items:flex-end;text-align:right;gap:3px;min-width:0}
.hero-countdown{color:#b8e6c7;font-size:12px;line-height:1.3;font-weight:750;font-variant-numeric:tabular-nums;white-space:nowrap}
.match-countdown{display:flex;flex-direction:column;align-items:center;gap:2px;width:100%;text-align:center}
.countdown-label{font-size:11px!important;font-weight:700;color:#a9d6b7!important;margin:0!important}
.countdown-days{font-size:18px;line-height:1.2;color:#d3edda;font-weight:750}
.countdown-clock{font:800 30px/1.08 "Arial Narrow","Segoe UI",sans-serif;letter-spacing:-.7px;color:#f1f8ef;font-variant-numeric:tabular-nums;white-space:nowrap}
.score-circle .countdown-kickoff{font-size:11px;white-space:nowrap;margin-top:6px}
@media(max-width:760px){.hero-countdown{font-size:11px;white-space:normal}.countdown-days{font-size:12px}.countdown-clock{font-size:19px;letter-spacing:-.6px}.countdown-label{font-size:9px!important}.score-circle .countdown-kickoff{font-size:8px;white-space:normal;max-width:80px;margin-top:3px}.sectionhead h2.eyebrow{font-size:12px}}
@media(max-width:360px){.countdown-clock{font-size:17px}.hero-countdown{font-size:10px}}
/* Day and night share the identical camera coordinates, masking and animation path. */
.camera-world .tunnel-art{position:absolute;inset:0;width:100%;height:100%;object-fit:fill;transform:none}
.camera-world .day-layer{opacity:0;transition:opacity 600ms ease-in-out;will-change:opacity}
.theme-day .camera-world .day-layer{opacity:1}
.camera-world .pitch-layer::after{content:"";position:absolute;left:0;right:0;bottom:calc(100% - 2px);height:calc(16% + 2px);background:url('/images/football-pitch-morning.webp') center top/100% 625%;transform:scaleY(-1);opacity:0;transition:opacity 600ms ease-in-out}
.theme-day .camera-world .pitch-layer::after{opacity:1}
.theme-day.public-home{--nav:#f1f2e6;--ink:#123a2b;--paper:#f7f7ef;--panel:#fff;--line:#c9d6c3;background:var(--paper)}
.theme-day .home-nav{background:#f2f1e7;color:#173c2b;border-color:#c7d6c2}
.theme-day .home-brand,.theme-day .nav-inner nav a{color:#153d2d}
.theme-day .nav-inner nav a:hover{color:#267448}
.theme-day .nav-button{background:#e5ecdf;color:#153b2c;border-color:#afc2ad}
.theme-day .nav-button.signin{background:#164b35;color:#f5f8ed;border-color:#164b35}
.theme-day .hero-card{background:#f4f5e6e8;border-color:#bad0b6;color:#153d2d}
.theme-day .hero-card-top,.theme-day .hero-card-top small,.theme-day .hero-card-teams b,.theme-day .hero-countdown{color:#1c583b}
.theme-day .scroll-cue{background:#f2f3e8ed;color:#173b2a}
.theme-day .sectionhead h2.eyebrow,.theme-day .sectionhead>p{color:#153e2a;text-shadow:0 1px 2px #ffffff70}
.theme-day .scoreboard,.theme-day .glass-panel{background:#f2f3e6e8;border-color:#779b7b;color:#173f2d}
.theme-day .scorehead,.theme-day .scorefoot,.theme-day .match-date,.theme-day .match-state,.theme-day .table-note,.theme-day .glass-panel th{color:#375a42}
.theme-day .status-badge{background:#deebd5;color:#245539}
.theme-day .status-badge.live{background:#246442;color:#f5f8ed}
.theme-day .team-mark{background:#184a35;color:#eff5e9;border-color:#386d50}
.theme-day .score-circle{border-color:#578663}
.theme-day .score,.theme-day .countdown-clock{color:#173f2d}
.theme-day .score-circle small,.theme-day .countdown-label,.theme-day .countdown-days{color:#31583d!important}
.theme-day .text-button{color:#245a3b}
.theme-day .group-chip,.theme-day .panel-head select,.theme-day .fixture-score{background:#dce9d3;color:#204f34;border-color:#9db89b}
.theme-day .fixture-row{border-color:#b5cbb1}
.theme-day .glass-panel tbody tr.leader{background:#b9d6b5}
.theme-day .no-match p,.theme-day .empty{color:#31583c}
.theme-day .no-match .eyebrow{color:#305d3c}
.theme-day .no-match h3{color:#173f2d}
.theme-day .nav-inner nav{color:#173b2a}
.theme-day .hero .eyebrow{color:#ccebcf;text-shadow:0 1px 6px #092a1b}
.theme-day .hero h1,.theme-day .hero .tagline{text-shadow:0 1px 7px #0b271f80}
.theme-day .hero h1.my-title{color:#f5faf4}
.home-nav,.nav-button,.hero-card,.scoreboard,.glass-panel,.score-circle,.team-mark,.fixture-score,.status-badge,.scroll-cue{transition:background-color 450ms ease,color 250ms ease,border-color 450ms ease}
.preference-error{margin:0;padding:6px 5%;font-weight:600;color:#a44727;background:#fff3db;font-size:12px}
@media(max-width:1150px){.theme-day .nav-inner nav{background:#f1f2e6}}
.theme-day .reduced .hero{background:linear-gradient(90deg,#041b1455,transparent),url('/images/football-tunnel-morning.webp') center/cover}
.theme-day .reduced .match-zone{background:linear-gradient(#e8f0dd25,#e8f0dd20),url('/images/football-pitch-morning.webp') center/cover}
@media(prefers-reduced-motion:reduce){.camera-world .day-layer,.camera-world .pitch-layer::after,.home-nav,.nav-button,.hero-card,.scoreboard,.glass-panel,.score-circle,.team-mark,.fixture-score,.status-badge,.scroll-cue{transition:none}}
</style>
