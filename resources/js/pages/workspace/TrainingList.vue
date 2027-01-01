<script setup lang="ts">
import {Head,Link,router,usePage} from '@inertiajs/vue3';
import {computed,ref,watch} from 'vue';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
type Team={id:number;name:string;season:string;active:boolean;coach:boolean;captain:boolean};
type Training={id:number;title:string;start:string;end:string;venue:string;status:string;team:string;mine:{checked:string|null;mark:string|null}|null;coach:boolean;captain:boolean};
const p=defineProps<{teams:Team[];team:number;teamName:string|null;section:string;status:string;counts:Record<string,number>;rows:{data:Training[];current_page:number;last_page:number;prev_page_url:string|null;next_page_url:string|null};canPlan:boolean;committee:boolean}>();
const page=usePage(),tr=(k:string)=>(page.props.trainingCopy as Record<string,string>)?.[k]??k;
const selected=ref(p.team),filter=ref(p.status),creating=ref(false),busy=ref(false);
const teamData=computed(()=>p.teams.find(t=>t.id===p.team));
const base=computed(()=>p.committee?'/committee/teams/'+p.team+'/training':'/my/training');
const errors=computed(()=>page.props.errors as Record<string,string>);
const form=ref({team:p.team,title:'',venue:'',start:'',end:'',instructions:''});
watch(()=>p.team,()=>{form.value.team=p.team;selected.value=p.team;creating.value=false;});
function navigate(section:string){router.get(p.committee?'/committee/teams/'+selected.value+'/training':'/my/training',{team:selected.value,section,status:''});}
function submit(){busy.value=true;router.post('/my/training',form.value,{onFinish:()=>busy.value=false});}
const date=(s:string)=>s.replace('T',' · ');
const isLeader=computed(()=>!!(teamData.value?.coach||teamData.value?.captain));
const actions=(f:Training)=>f.coach&&f.status==='closed'?'review':f.status==='open'&&f.coach?'collect':'view';
</script>
<template><Head :title="tr('training')"/><WorkspaceLayout section="training"><div class="s7">
<div class="s7-head"><div><p class="fp-kicker">{{teamName??tr('training')}} <template v-if="teamData">· {{teamData.season}}</template></p><h1>{{tr(creating?'create':committee?'training_summary':'training')}}</h1><p v-if="committee">{{tr('committee_intro')}}</p></div><button v-if="canPlan&&!creating" class="fp-primary" @click="creating=true">{{tr('create')}}</button></div>
<div v-if="Object.keys(errors??{}).length" class="s4-alert" role="alert"><p v-for="(e,k) in errors" :key="k">{{e}}</p></div>
<section v-if="creating" class="fp-card s7-panel"><h2>{{tr('details')}}</h2><form class="s7-form" @submit.prevent="submit"><label class="fp-field"><span>{{tr('team')}}</span><select v-model.number="form.team" class="fp-input"><option v-for="t in teams.filter(x=>x.coach||x.captain)" :key="t.id" :value="t.id">{{t.name}}</option></select></label><label class="fp-field"><span>{{tr('title')}}</span><input v-model="form.title" required maxlength="120" class="fp-input"/></label><label class="fp-field"><span>{{tr('start')}}</span><input v-model="form.start" required type="datetime-local" class="fp-input"/></label><label class="fp-field"><span>{{tr('end')}}</span><input v-model="form.end" required type="datetime-local" class="fp-input"/></label><label class="fp-field s7-full"><span>{{tr('venue')}}</span><input v-model="form.venue" required maxlength="160" class="fp-input"/></label><label class="fp-field s7-full"><span>{{tr('instructions')}}</span><textarea v-model="form.instructions" class="fp-input" maxlength="2000"/></label><p class="s7-info s7-full">{{tr('separate')}}</p><div class="s7-actions s7-full"><button type="button" class="fp-outline" @click="creating=false">{{tr('cancel')}}</button><button class="fp-primary" :disabled="busy">{{tr('save')}}</button></div></form></section>
<template v-else-if="team">
<nav class="s7-tabs"><button v-for="k in ['upcoming','history']" :key="k" :class="{active:section===k}" @click="navigate(k)">{{tr(!isLeader&&!committee?(k==='history'?'my_attendance':'training'):k)}}</button></nav>
<label v-if="teams.length>1" class="fp-field s7-team"><span>{{tr('team')}}</span><select v-model.number="selected" class="fp-input" @change="navigate(section)"><option v-for="t in teams" :key="t.id" :value="t.id">{{t.name}}</option></select></label>
<div v-if="isLeader||committee" class="s7-metrics"><div v-for="k in ['upcoming','open','closed','finalized']" :key="k" class="fp-card s7-metric"><span>{{tr(k)}}</span><strong>{{counts[k]}}</strong></div></div>
<section class="fp-card s7-panel"><div class="s7-head"><div><h2>{{tr('team_sessions')}}</h2><p v-if="committee">{{tr('read_only')}}</p></div><label class="fp-field"><span>{{tr('status')}}</span><select v-model="filter" class="fp-input" @change="router.get(base,{team:p.team,section:p.section,status:filter})"><option value="">{{tr('all')}}</option><option v-for="k in (section==='history'?['finalized','cancelled']:['scheduled','open','closed'])" :key="k" :value="k">{{tr(k)}}</option></select></label></div>
<div class="s7-row s7-row-head"><span>{{tr('title')}}</span><span>{{tr('start')}} / {{tr('venue')}}</span><span>{{tr('attendance')}}</span><span>{{tr('view')}}</span></div>
<div v-for="f in rows.data" :key="f.id" class="s7-row"><div><strong>{{f.title}}</strong><small>{{f.team}}</small></div><div>{{date(f.start)}}<small>{{f.venue}}</small></div><div><span class="fp-badge" :class="{positive:f.status==='finalized'||f.status==='open'}">{{tr(!isLeader&&!committee&&f.mine?.mark?f.mine.mark:f.status)}}</span></div><Link class="fp-outline" :href="base+'/'+f.id">{{tr(actions(f))}}</Link></div><p v-if="!rows.data.length" class="s7-empty">{{tr('no_sessions')}}</p><div v-if="rows.last_page>1" class="s7-actions"><Link v-if="rows.prev_page_url" :href="rows.prev_page_url" class="fp-outline">{{tr('previous')}}</Link><span>{{rows.current_page}} / {{rows.last_page}}</span><Link v-if="rows.next_page_url" :href="rows.next_page_url" class="fp-outline">{{tr('next')}}</Link></div></section></template><section v-else class="fp-card s7-panel"><p>{{tr('no_team')}}</p></section>
</div></WorkspaceLayout></template>
