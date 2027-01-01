<script setup lang="ts">
import { Bell, CheckCheck, ChevronRight } from '@lucide/vue';
import { Link,router,usePage } from '@inertiajs/vue3';
import { computed,ref,onMounted,onBeforeUnmount,watch } from 'vue';
import { useFootball } from '@/composables/useFootball';
import { useNoticeCenter,noticeJson,type Realtime,type Notice,type Feed } from '@/composables/useNoticeCenter';
import NoticeRows from './NoticeRows.vue';
const {user,locale}=useFootball(),page=usePage(),tr=(k:string)=>(page.props.noticeCopy as Record<string,string>)?.[k]??k;
const {recent,unread,tick,failed,reconnecting,loaded,sessionEpoch,start,refresh,markAll}=useNoticeCenter();
const open=ref(false),filter=ref<'all'|'unread'>('all'),wrap=ref<HTMLElement|null>(null),busy=ref(false),unreadRecent=ref<Notice[]>([]),unreadLoading=ref(false),unreadError=ref(false);
let unreadSequence=0;
const config=computed(()=>page.props.realtime as Realtime|null);
const rows=computed(()=>filter.value==='all'?recent.value:unreadRecent.value);
const back=computed(()=>page.url.startsWith('/notifications')?'/dashboard':page.url);
async function loadUnread(){if(filter.value!=='unread'||!open.value)return;const seq=++unreadSequence;const epoch=sessionEpoch.value;unreadLoading.value=true;try{const d=await noticeJson<Feed>('/notifications/feed?recent=1&filter=unread');if(seq===unreadSequence&&epoch===sessionEpoch.value){unreadRecent.value=d.rows;unreadError.value=false;}}catch{if(seq===unreadSequence&&epoch===sessionEpoch.value)unreadError.value=true;}finally{if(seq===unreadSequence)unreadLoading.value=false;}}
function choose(f:'all'|'unread'){filter.value=f;unreadSequence++;unreadRecent.value=[];unreadError.value=false;void loadUnread()}
function toggle(){if(window.innerWidth<=800){router.get('/notifications',{back:back.value});return;}open.value=!open.value;if(open.value){void refresh();void loadUnread();}}
function outside(e:MouseEvent){if(open.value&&!wrap.value?.contains(e.target as Node))open.value=false;}
function escape(e:KeyboardEvent){if(e.key==='Escape')open.value=false;}
async function allRead(){busy.value=true;try{await markAll();await loadUnread()}catch{failed.value=true}finally{busy.value=false}}
onMounted(()=>{if(user.value)start(user.value.id,config.value);document.addEventListener('click',outside);document.addEventListener('keydown',escape)});
onBeforeUnmount(()=>{unreadSequence++;document.removeEventListener('click',outside);document.removeEventListener('keydown',escape)});
watch(locale,()=>void refresh());watch(()=>page.url,()=>{open.value=false;});watch(tick,()=>void loadUnread());watch(sessionEpoch,()=>{unreadSequence++;unreadRecent.value=[];unreadError.value=false;unreadLoading.value=false;open.value=false;});
</script>
<template><div ref="wrap" class="s8-bell-wrap">
    <button type="button" class="fp-outline s8-bell" :aria-label="tr('notifications')+(unread?' '+unread:'')" :aria-expanded="open" @click="toggle"><Bell :size="20"/><span v-if="unread" class="s8-badge-count" data-notice-count>{{unread>99?'99+':unread}}</span></button>
    <section v-if="open" class="s8-popover" :aria-label="tr('notifications')">
        <div class="s8-pop-head"><div><h2>{{tr('notifications')}}</h2><small>{{unread}} {{tr('unread')}}</small></div><button v-if="unread" type="button" class="s8-mark-all" :disabled="busy" @click="allRead"><CheckCheck :size="16"/>{{tr('mark_all')}}</button></div>
        <div class="s8-tabs"><button type="button" :class="{chosen:filter==='all'}" @click="choose('all')">{{tr('all')}}</button><button type="button" :class="{chosen:filter==='unread'}" @click="choose('unread')">{{tr('unread')}} <span>{{unread}}</span></button></div>
        <div v-if="failed||(filter==='unread'&&unreadError)" class="s8-status">{{tr('no_connection')}} <button type="button" class="s8-mark-all" @click="refresh();loadUnread()">{{tr('retry')}}</button></div><div v-else-if="config&&reconnecting" class="s8-status">{{tr('reconnecting')}}</div>
        <div class="s8-pop-list"><p v-if="(!loaded&&!failed)||(filter==='unread'&&unreadLoading&&!rows.length)" class="s8-loading">{{tr('loading')}}</p><NoticeRows v-else-if="rows.length||(!failed&&!(filter==='unread'&&unreadError))" :rows="rows"/></div>
        <Link :href="'/notifications?back='+encodeURIComponent(back)" class="s8-pop-footer" @click="open=false">{{tr('view_all')}} <ChevronRight :size="16"/></Link>
    </section>
</div></template>
