<script setup lang="ts">
import { Head,Link,usePage } from '@inertiajs/vue3';
import { ArrowLeft,CheckCheck,Wifi,Info } from '@lucide/vue';
import { ref,watch,onMounted,computed } from 'vue';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
import NoticeRows from '@/components/football/NoticeRows.vue';
import { useNoticeCenter,noticeJson,type Feed,type Notice } from '@/composables/useNoticeCenter';
const p=defineProps<{filter:string}>();
const page=usePage(),tr=(k:string)=>(page.props.noticeCopy as Record<string,string>)?.[k]??k;
const {unread,tick,reconnecting,sessionEpoch,markAll}=useNoticeCenter();
const filter=ref(p.filter==='unread'?'unread':'all'),rows=ref<Notice[]>([]),current=ref(1),last=ref(1),loading=ref(true),error=ref(false),busy=ref(false);
let seq=0;
const unavailable=computed(()=>new URLSearchParams(page.url.split('?')[1]||'').get('unavailable')==='1');
const back=computed(()=>{const v=new URLSearchParams(page.url.split('?')[1]||'').get('back');return v&&v.startsWith('/')&&!v.startsWith('//')&&!v.startsWith('/notifications')&&!v.includes('\\')?v:'/dashboard'});
async function load(){const id=++seq;const epoch=sessionEpoch.value;try{const d=await noticeJson<Feed>('/notifications/feed?filter='+filter.value+'&page='+current.value);if(id!==seq||epoch!==sessionEpoch.value)return;last.value=d.last_page;if(current.value>last.value){current.value=last.value;void load();return;}rows.value=d.rows;error.value=false;}catch{if(id===seq&&epoch===sessionEpoch.value)error.value=true;}finally{if(id===seq)loading.value=false;}}
function choose(f:string){if(filter.value===f)return;filter.value=f;current.value=1;rows.value=[];loading.value=true;error.value=false;void load()}
function go(n:number){current.value=n;void load()}
async function allRead(){busy.value=true;try{await markAll();current.value=1;await load()}catch{error.value=true}finally{busy.value=false}}
onMounted(load);watch(tick,()=>void load());watch(()=>page.props.locale,()=>void load());watch(sessionEpoch,()=>{seq++;rows.value=[];current.value=1;last.value=1;loading.value=true;error.value=false;void load();});
</script>
<template><Head :title="tr('notifications')"/><WorkspaceLayout section="notifications"><div class="s8-inbox">
<div class="s8-notice-heading"><Link :href="back" class="s8-back-link" :aria-label="tr('back')"><ArrowLeft :size="22"/></Link><div><h1>{{tr('notifications')}}</h1></div><button v-if="unread" type="button" class="s8-mark-all" :disabled="busy" @click="allRead"><CheckCheck :size="18"/>{{tr('mark_all')}}</button></div>
<section class="s8-inbox-panel">
<div class="s8-tabs"><button type="button" :class="{chosen:filter==='all'}" @click="choose('all')">{{tr('all')}}</button><button type="button" :class="{chosen:filter==='unread'}" @click="choose('unread')">{{tr('unread')}} <span>{{unread}}</span></button></div>
<div v-if="unavailable" class="s8-status"><Info :size="16"/>{{tr('unavailable')}}</div>
<div v-if="page.props.realtime&&reconnecting" class="s8-status"><Wifi :size="16"/>{{tr('reconnecting')}}</div>
<div v-if="error" class="s8-status">{{tr('no_connection')}} <button type="button" class="s8-mark-all" @click="load">{{tr('retry')}}</button></div>
<p v-if="loading" class="s8-loading">{{tr('loading')}}</p><NoticeRows v-else-if="rows.length||!error" :rows="rows"/>
<div v-if="last>1" class="s8-pages"><button class="fp-outline" :disabled="current<=1" @click="go(current-1)">{{tr('previous')}}</button><span>{{current}} / {{last}}</span><button class="fp-outline" :disabled="current>=last" @click="go(current+1)">{{tr('next')}}</button></div>
</section></div></WorkspaceLayout></template>
