<script setup lang="ts">
import { Head,Link,router,usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Megaphone,Plus } from '@lucide/vue';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
type Announcement={id:number;title:string;audience:string;status:string;updated:string;published:string|null;season:string;manage:boolean};
const p=defineProps<{rows:{data:Announcement[];total:number;current_page:number;last_page:number;prev_page_url:string|null;next_page_url:string|null};seasons:{id:number;name:string;status:string}[];season:number|null;status:string;search:string;canCreate:boolean;committee:boolean}>();
const page=usePage(),tr=(k:string)=>(page.props.noticeCopy as Record<string,string>)?.[k]??k;
const season=ref(p.season),status=ref(p.status),search=ref(p.search);
function nav(s=status.value){status.value=s;router.get('/announcements',{season:season.value,status:s,search:search.value},{preserveState:true});}
function audience(a:string){return tr(a==='all'?'all_teams':a)}
</script>
<template><Head :title="tr('announcements')"/><WorkspaceLayout section="announcements"><div class="s8-ann-main">
<div class="s8-ann-head"><div><p class="fp-eyebrow">UCSH Football</p><h1 class="fp-title">{{tr('announcements')}}</h1><p>{{tr('headline')}}</p></div><Link v-if="canCreate" class="fp-primary" :href="'/announcements/create?season='+season"><Plus :size="18"/>{{tr(committee?'create':'team_create')}}</Link></div>
<div v-if="committee||canCreate" class="s8-ann-tabs"><button v-for="s in ['','draft','published','withdrawn']" :key="s" type="button" :class="{active:status===s}" @click="nav(s)">{{tr(s||'all')}}</button></div>
<section class="fp-card s8-ann-card"><h2>{{tr('announcements')}}</h2><form class="s8-ann-toolbar" @submit.prevent="nav()"><input v-model="search" class="fp-input" :placeholder="tr('search')" :aria-label="tr('search')" @change="nav()"/><select v-model="season" class="fp-input" :aria-label="tr('season')" @change="nav()"><option v-for="s in seasons" :key="s.id" :value="s.id">{{s.name}}</option></select></form>
<div v-for="a in rows.data" :key="a.id" class="s8-ann-row"><span class="s8-ann-icon"><Megaphone :size="20"/></span><div><strong>{{a.title}}</strong><small>{{audience(a.audience)}} · {{a.published||a.updated}}</small></div><span class="fp-badge" :class="{positive:a.status==='published'}">{{tr(a.status)}}</span><Link class="fp-outline" :href="'/announcements/'+a.id">{{tr('view')}}</Link></div>
<p v-if="!rows.data.length">{{tr('no_announcements')}}</p><div v-if="rows.last_page>1" class="s8-ann-actions"><Link v-if="rows.prev_page_url" class="fp-outline" :href="rows.prev_page_url">{{tr('previous')}}</Link><span>{{rows.current_page}} / {{rows.last_page}}</span><Link v-if="rows.next_page_url" class="fp-outline" :href="rows.next_page_url">{{tr('next')}}</Link></div></section>
</div></WorkspaceLayout></template>