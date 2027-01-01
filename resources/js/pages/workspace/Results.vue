<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
import { useCompetitionWorkspace } from '@/composables/useCompetitionWorkspace';
import { useMatches, type Fixture } from '@/composables/useMatches';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription } from '@/components/ui/dialog';
type Match = Fixture & {live_home:number|null;live_away:number|null;official:number[]|null;can_start:boolean;can_write:boolean};
type Ranking = {id:number;name:string;rank:number|null;p:number;w:number;d:number;l:number;gf:number;ga:number;gd:number;pts:number};
type Tie = {fingerprint:string;teams:Ranking[];rank:number;method:string};
type Table = {key:string;complete:boolean;rows:Ranking[];ties:Tie[]};
type Path = {id:number;number:number;home:string|null;away:string|null;winner:string|null;score:number[]|null;kind:string;phase:string};
const p=defineProps<{rows:{data:Match[];total:number;prev_page_url:string|null;next_page_url:string|null;current_page:number;last_page:number};counts:Record<string,number>;projection:{tables:Table[];matches:Path[];complete:boolean;champion:string|null};filter:string;search:string;phase:string;phases:{key:string;label:string}[];writable:boolean}>();
const {context,tabUrl,tr:ct,withListContext}=useCompetitionWorkspace();
const {date}=useMatches(); const page=usePage();
const tr=(k:string)=>(page.props.resultCopy as Record<string,string>)?.[k]??k;
const selected=ref(p.filter||''), search=ref(p.search||''), phase=ref(p.phase||'');
const section=computed(()=>new URLSearchParams(page.url.split('?')[1]??'').get('section')==='standings'?'standings':'matches');
const url=computed(()=>tabUrl('results'));
const errors=computed(()=>page.props.errors as Record<string,string>);
const tie=ref<Tie|null>(null), tieKey=ref(''), order=ref<number[]>([]), evidence=ref(''), dialog=ref(false), busy=ref(false), completeDialog=ref(false);
function begin(t:Table,x:Tie){tie.value=x;tieKey.value=t.key;order.value=x.teams.map(()=>0);evidence.value='';dialog.value=true;}
function resolve(){if(!tie.value)return;busy.value=true;router.post(url.value+'/resolve',{key:tieKey.value,fingerprint:tie.value.fingerprint,ranking:order.value,evidence:evidence.value},{onSuccess:()=>dialog.value=false,onFinish:()=>busy.value=false});}
function finish(){busy.value=true;router.post(url.value+'/complete',{confirmed:true},{onSuccess:()=>completeDialog.value=false,onFinish:()=>busy.value=false});}
const status=(f:Match)=>!f.published?'unpublished':f.pending?'pending':f.status;
const label=(f:Match)=>f.status==='live'&&f.can_write?'manage_score':f.status==='awaiting_result'&&f.can_write?'direct':f.status==='finalized'?'view_result':f.can_start?'start':'view';
const tableName=(key:string)=>key==='league'?tr('league'):tr('group')+' '+String.fromCharCode(65+Number(key.split(':')[1]));
</script>
<template>
<Head :title="tr('title')"/>
<WorkspaceLayout section="results">
<div class="s5">
    <nav class="s5-sections"><Link :href="url" :class="{active:section==='matches'}">{{tr('matches')}}</Link><Link :href="url+'?section=standings'" :class="{active:section==='standings'}">{{tr('standings')}}</Link><Link :href="'/committee/competitions/'+context?.id+'/records'">{{tr('records')}}</Link></nav>
    <div v-if="Object.keys(errors??{}).length" class="s4-alert" role="alert"><p v-for="(e,k) in errors" :key="k">{{e}}</p></div>
    <template v-if="section==='matches'">
        <div class="s5-metrics"><div v-for="k in ['live','awaiting_result','finalized','pending']" :key="k" class="fp-card s4-metric"><span>{{tr(k)}}</span><strong>{{counts[k]}}<template v-if="k==='finalized'"> / {{counts.total}}</template></strong></div></div>
        <section class="fp-card s5-panel"><div class="s5-heading"><div><h2>{{tr('matches')}}</h2><p>{{tr('live_hint')}}</p></div></div><form class="s5-filters" @submit.prevent="router.get(url,{status:selected,search,phase},{preserveScroll:true})"><label class="fp-field"><span>{{tr('search')}}</span><input v-model="search" class="fp-input"/></label><label class="fp-field"><span>{{tr('phase')}}</span><select v-model="phase" class="fp-input"><option value="">{{tr('all_phases')}}</option><option v-for="v in phases" :key="v.key" :value="v.key">{{v.label}}</option></select></label><label class="fp-field"><span>{{tr('status')}}</span><select v-model="selected" class="fp-input"><option value="">{{tr('all')}}</option><option v-for="k in ['scheduled','live','awaiting_result','finalized','pending','unpublished']" :key="k" :value="k">{{tr(k)}}</option></select></label><button class="fp-outline">{{tr('filter')}}</button></form><div class="s5-table-head"><span>{{tr('match')}}</span><span>{{tr('team')}}</span><span>{{tr('scoreboard')}}</span><span>{{tr('status')}}</span><span>{{tr('view')}}</span></div>
        <div v-for="f in rows.data" :key="f.id" class="s5-match-row"><div><strong>M{{String(f.number).padStart(2,'0')}}</strong><small>{{f.phase}}</small></div><div><strong>{{f.home}} <span class="s4-vs">vs</span> {{f.away}}</strong><small>{{date(f.kickoff)}} · {{f.venue??'—'}}</small></div><strong class="s5-score-small">{{f.official?.join(' – ')??(f.live_home!==null?f.live_home+' – '+f.live_away:'—')}}</strong><span class="fp-badge" :class="{positive:f.status==='finalized'||f.status==='live'}">{{['workflow_waiting','workflow_start'].includes(f.workflow_state??'')?ct(f.workflow_state!):tr(status(f))}}</span><Link :href="withListContext(url+'/'+f.id)" :class="f.can_start||f.status==='live'||f.status==='awaiting_result'?'fp-primary':'fp-outline'">{{tr(label(f))}}</Link></div>
        <p v-if="!rows.data.length" class="s5-empty">{{tr('no_matches')}}</p>
        <div v-if="rows.last_page>1" class="s5-pagination"><Link v-if="rows.prev_page_url" class="fp-outline" :href="rows.prev_page_url">{{tr('previous')}}</Link><span>{{rows.current_page}} / {{rows.last_page}}</span><Link v-if="rows.next_page_url" class="fp-outline" :href="rows.next_page_url">{{tr('next')}}</Link></div></section>
    </template>
    <template v-else>
        <section v-for="t in projection.tables" :key="t.key" class="fp-card s5-panel"><div class="s5-heading"><h2>{{tableName(t.key)}}</h2><span class="fp-badge" :class="{positive:t.complete&&t.ties.length===0}">{{tr(t.complete&&!t.ties.length?'resolved':t.complete?'tie':'in_progress')}}</span></div><div class="s5-table-wrap"><table class="s5-table"><thead><tr><th>{{tr('rank')}}</th><th>{{tr('team')}}</th><th v-for="k in ['played','wins','draws','losses','gf','ga','gd','points']" :key="k">{{tr(k)}}</th></tr></thead><tbody><tr v-for="r in t.rows" :key="r.id"><td>{{r.rank??'—'}}</td><th>{{r.name}}</th><td>{{r.p}}</td><td>{{r.w}}</td><td>{{r.d}}</td><td>{{r.l}}</td><td>{{r.gf}}</td><td>{{r.ga}}</td><td>{{r.gd}}</td><td><strong>{{r.pts}}</strong></td></tr></tbody></table></div><div v-for="x in t.ties" :key="x.fingerprint" class="s5-callout"><div><strong>{{tr('tie')}} · {{tr(x.method)}}</strong><p>{{x.teams.map(r=>r.name).join(' / ')}}</p></div><button v-if="writable" class="fp-outline" @click="begin(t,x)">{{tr('resolve')}}</button></div></section>
        <section v-if="projection.matches.some(m=>!['group','league'].includes(m.kind))" class="fp-card s5-panel"><h2>{{tr('progression')}}</h2><div v-for="f in projection.matches.filter(m=>!['group','league'].includes(m.kind))" :key="f.id" class="s5-path"><div><small>{{f.phase}} · M{{f.number}}</small><strong>{{f.home??tr('pending')}} vs {{f.away??tr('pending')}}</strong></div><strong>{{f.score?.join(' – ')??'—'}}</strong><span v-if="f.winner" class="fp-badge positive">{{tr('winner')}}: {{f.winner}}</span></div></section>
        <section class="fp-card s5-panel s5-heading"><div><h2>{{tr(context?.status==='completed'?'completed':'complete')}}</h2><p v-if="projection.champion">{{tr('champion')}}: <strong>{{projection.champion}}</strong></p><p v-else>{{tr('incomplete')}}</p></div><button v-if="writable&&projection.complete" class="fp-primary" @click="completeDialog=true">{{tr('complete')}}</button></section>
    </template>
</div>
<Dialog v-model:open="dialog"><DialogContent><DialogHeader><DialogTitle>{{tr('resolve')}}</DialogTitle><DialogDescription>{{tr('tie_hint')}}</DialogDescription></DialogHeader><div class="s5-form"><label v-for="(_,i) in order" :key="i" class="fp-field"><span>{{tr('rank')}} {{(tie?.rank??1)+i}}</span><select v-model.number="order[i]" class="fp-input"><option :value="0">{{tr('team')}}</option><option v-for="team in tie?.teams" :key="team.id" :value="team.id" :disabled="order.includes(team.id)&&order[i]!==team.id">{{team.name}}</option></select></label><label class="fp-field"><span>{{tr('evidence')}}</span><textarea v-model="evidence" class="fp-input"/></label><p v-for="(e,k) in errors" :key="k" class="fp-error" role="alert">{{e}}</p><div class="s5-actions"><button class="fp-outline" @click="dialog=false">{{tr('cancel')}}</button><button class="fp-primary" :disabled="busy||order.includes(0)||!evidence.trim()" @click="resolve">{{tr('confirm')}}</button></div></div></DialogContent></Dialog>
<Dialog v-model:open="completeDialog"><DialogContent><DialogHeader><DialogTitle>{{tr('complete')}}</DialogTitle><DialogDescription>{{tr('complete_confirm')}}</DialogDescription></DialogHeader><div class="s5-actions"><button class="fp-outline" @click="completeDialog=false">{{tr('cancel')}}</button><button class="fp-primary" :disabled="busy" @click="finish">{{tr('confirm')}}</button></div></DialogContent></Dialog>
</WorkspaceLayout>
</template>
