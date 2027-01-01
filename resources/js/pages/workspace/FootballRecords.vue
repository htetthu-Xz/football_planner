<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { ArrowLeft, ArrowRight, LockKeyhole, Plus, Trophy, Info, Search } from '@lucide/vue';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
type Team={id:number;season_team_id:number;name:string;rank:number|null;p:number;w:number;d:number;l:number;gf:number;ga:number};
type Player={id:number;player_id:number|null;team_id:number;season_team_id:number;team:string;name:string;jersey:number;position:string;apps:number;goals:number;yellow:number;red:number};
type Candidate={id:number;name:string;team:string;jersey:number;position:string};
type Award={id:number;revision:number;category:string;custom_title:string|null;player_name:string;team_name:string;roster_member_id:number;jersey:number;note:string|null;status:string;withdraw_reason:string|null};
type Competition={id:number;name:string;status:string;champion?:string|null;format?:string|null;match_count?:number;finalized_count?:number;integrity_warning?:boolean};
type Records={teams:Team[];complete:boolean;champion:string|null;final:{home:string;away:string;score:number[];penalties:number[]|null}|null;match_count:number;finalized_count:number;total_goals:number;format:string|null;frozen:boolean;integrity_warning:boolean};
type Pager={data:Player[];total:number;current_page:number;last_page:number;prev_page_url:string|null;next_page_url:string|null};
const p=defineProps<{mode:'season'|'competition';tab:string;base:string;awardsBase:string;back:string;season:{id:number;name:string;status:string};competition:Competition|null;competitions?:Competition[];seasonTeams?:number;publishedCount?:number;records?:Records;players?:Pager|null;filters?:{q:string;team:number};awards:Award[];candidates:Candidate[];categories:string[];canManage:boolean;recordsCopy:Record<string,string>}>();
const page=usePage();
const tr=(key:string)=>p.recordsCopy[key]??key;
const position=(key:string)=>(page.props.stageCopy as Record<string,string>|undefined)?.[key]??key;
const seasonMode=computed(()=>p.mode==='season');
const archived=computed(()=>p.season.status==='archived'||p.competition?.status==='archived');
const fromSeason=computed(()=>!seasonMode.value&&p.back.includes('/committee/seasons/'));
const contextQuery=computed(()=>fromSeason.value?'&from=season':'');
const tabUrl=(tab:string)=>p.base+'?tab='+tab+contextQuery.value;
const competitionRecordsUrl=(id:number)=>'/committee/competitions/'+id+'/records?from=season';
const search=ref(p.filters?.q??''),teamFilter=ref(p.filters?.team??0);
watch(()=>p.filters,f=>{search.value=f?.q??'';teamFilter.value=f?.team??0});
function filterPlayers(){router.get(p.base,{tab:'players',q:search.value,team:teamFilter.value,...(fromSeason.value?{from:'season'}:{})},{preserveScroll:true,preserveState:true,replace:true});}
const rankLabel=(rank:number|null)=>rank===1?tr('first_prize'):rank===2?tr('second_prize'):rank===3?tr('third_prize'):rank===4?tr('consolation_prize'):rank===null?'—':String(rank);
const awardName=(a:Award)=>a.category==='custom'?a.custom_title??'':tr(a.category);
const totalSeasonMatches=computed(()=>(p.competitions??[]).reduce((n,c)=>n+(c.finalized_count??0),0));
const errors=ref<Record<string,string>>({}),busy=ref(false);
const dialog=ref<'form'|'manage'|'confirm'|null>(null);
const editing=ref<Award|null>(null),managed=ref<Award|null>(null);
const category=ref(''),customTitle=ref(''),recipient=ref(0),note=ref(''),recipientSearch=ref('');
const action=ref<'publish_form'|'publish'|'discard'|'withdraw'>('publish_form'),returnDialog=ref<'form'|'manage'>('form'),reason=ref('');
const chosen=computed(()=>p.candidates.find(x=>x.id===recipient.value));
const candidateOptions=computed(()=>{const q=recipientSearch.value.toLocaleLowerCase().trim();return p.candidates.filter(c=>c.id===recipient.value||!q||[c.name,c.team,String(c.jersey),position(c.position)].join(' ').toLocaleLowerCase().includes(q));});
const validForm=computed(()=>!!category.value&&(category.value!=='custom'||!!customTitle.value.trim())&&!!chosen.value);
const awardTitle=computed(()=>category.value==='custom'?customTitle.value:tr(category.value));
const requestSuffix=computed(()=>fromSeason.value?'?from=season':'');
function close(){if(busy.value)return;dialog.value=null;errors.value={};}
function openForm(a:Award|null=null){editing.value=a;category.value=a?.category??'';customTitle.value=a?.custom_title??'';recipient.value=a?.roster_member_id??0;note.value=a?.note??'';recipientSearch.value='';errors.value={};dialog.value='form';}
function openManage(a:Award){managed.value=a;dialog.value='manage';errors.value={};}
function confirmAction(kind:typeof action.value,from:'form'|'manage'){action.value=kind;returnDialog.value=from;reason.value='';errors.value={};dialog.value='confirm';}
function send(method:'post'|'put',url:string,data:Record<string,string|number|boolean|null>,fallback:'form'|'manage'|'confirm'){
    if(busy.value)return;busy.value=true;errors.value={};router.visit(url+requestSuffix.value,{method,data,preserveState:true,preserveScroll:true,onError:e=>{errors.value=e;dialog.value=fallback},onSuccess:()=>{dialog.value=null;errors.value={};},onFinish:()=>{busy.value=false}});
}
function save(publish:boolean){
    if(!validForm.value)return;
    send(editing.value?'put':'post',p.awardsBase+(editing.value?'/'+editing.value.id:''),{category:category.value,custom_title:category.value==='custom'?customTitle.value:null,recipient:recipient.value,note:note.value,publish,...(editing.value?{revision:editing.value.revision}:{})},'form');
}
function confirm(){
    if(action.value==='publish_form'){save(true);return;}
    if(!managed.value || (action.value==='withdraw'&&!reason.value.trim()))return;
    send('post',p.awardsBase+'/'+managed.value.id+'/'+action.value,{revision:managed.value.revision,reason:reason.value},'confirm');
}
</script>
<template>
<Head :title="seasonMode?tr('season_records'):tr('records')"/>
<WorkspaceLayout :section="seasonMode?'seasons':'competitions'">
<div class="r9">
    <Link :href="back" class="fp-outline r9-back"><ArrowLeft :size="17"/>{{tr(seasonMode?'back_season':fromSeason?'back_season_records':'back_results')}}</Link>
    <div class="r9-header">
        <div><p class="fp-eyebrow">{{seasonMode?tr('season_records'):season.name}}</p>
            <h1 class="fp-title">{{seasonMode?(tab==='awards'?tr('season_awards'):season.name):competition?.name}}</h1>
            <p v-if="!seasonMode" class="r9-muted">{{(records?.format?tr(records.format)+' · ':'')+tr('records')}}</p>
        </div>
        <span class="fp-badge" :class="archived?'neutral':competition?.status==='completed'?'positive':'neutral'">{{tr(archived?'archived':competition?.status??'open_season')}}</span>
    </div>
    <template v-if="seasonMode&&tab==='history'">
        <div class="r9-metrics"><div v-for="m in [{label:'competitions',v:competitions?.length??0},{label:'teams',v:seasonTeams??0},{label:'official_matches',v:totalSeasonMatches}]" :key="m.label" class="fp-card r9-metric"><span>{{tr(m.label)}}</span><strong>{{m.v}}</strong></div></div>
        <section class="fp-card r9-panel">
            <div class="r9-head"><div><h2>{{tr('history')}}</h2></div></div>
            <div v-for="c in competitions" :key="c.id" class="r9-history-row"><div><strong>{{c.name}}</strong><p class="r9-muted">{{c.format?tr(c.format)+' · ':''}}{{c.finalized_count}} / {{c.match_count}} {{tr('official_matches')}}<template v-if="c.champion"> · {{tr('competition_champion')}}: {{c.champion}}</template></p><p v-if="c.integrity_warning" class="r9-muted">{{tr('integrity_warning')}}</p></div><div class="r9-actions"><span class="fp-badge" :class="c.status==='completed'?'positive':'neutral'">{{tr(c.status)}}</span><Link class="fp-outline" :href="competitionRecordsUrl(c.id)">{{tr('view_records')}}<ArrowRight :size="15"/></Link></div></div>
            <p v-if="!competitions?.length" class="r9-empty">{{tr('no_competitions')}}</p>
        </section>
        <section class="fp-card r9-panel"><div class="r9-head"><div><h2>{{tr('season_awards')}}</h2><p class="r9-muted">{{publishedCount??0}} {{tr('published_awards')}}</p></div><Link class="fp-outline" :href="tabUrl('awards')">{{tr('view_awards')}}<ArrowRight :size="15"/></Link></div>
            <div v-if="archived" class="fp-alert"><LockKeyhole :size="17"/><span>{{tr('archived_hint')}}</span></div>
        </section>
    </template>
    <template v-else>
        <nav v-if="!seasonMode" class="r9-tabs" :aria-label="tr('records')"><Link v-for="s in ['teams','players','awards']" :key="s" :href="tabUrl(s)" :class="{active:tab===s}" :aria-current="tab===s?'page':undefined">{{tr(s)}}</Link></nav>
        <Link v-else :href="tabUrl('history')" class="fp-outline r9-back">{{tr('back_season_records')}}</Link>
        <div v-if="records?.integrity_warning" class="fp-alert warning">{{tr('integrity_warning')}}</div>
        <div v-else-if="archived" class="fp-alert">{{tr('archived_hint')}}</div>
        <div v-else-if="competition?.status==='completed'&&records&&!records.frozen" class="fp-alert">{{tr('archive_pending')}}</div>
        <template v-if="tab==='teams'&&records">
            <section v-if="records.champion" class="r9-champion"><div class="r9-champion-info"><div class="r9-trophy"><Trophy :size="27"/></div><div><small>{{tr('competition_champion')}}</small><strong>{{records.champion}}</strong><p v-if="records.final">{{records.final.home}} vs {{records.final.away}}</p></div></div><div v-if="records.final" class="r9-score"><strong>{{records.final.score.join(' – ')}}</strong><small>{{tr('official_final')}}</small><small v-if="records.final.penalties">({{records.final.penalties.join(' – ')}})</small></div></section>
            <div v-else-if="!records.complete" class="fp-alert">{{tr('not_final')}}</div>
            <div class="r9-metrics"><div class="fp-card r9-metric"><span>{{tr('teams')}}</span><strong>{{records.teams.length}}</strong><small>{{tr('approved_entrants')}}</small></div><div class="fp-card r9-metric"><span>{{tr('official_matches')}}</span><strong>{{records.finalized_count}} / {{records.match_count}}</strong><small>{{tr('finalized')}}</small></div><div class="fp-card r9-metric"><span>{{tr('total_goals')}}</span><strong>{{records.total_goals}}</strong><small>{{tr('excludes_shootouts')}}</small></div></div>
            <section class="fp-card r9-panel"><div class="r9-head"><div><h2>{{tr('team_statistics')}}</h2><p class="r9-muted">{{tr('team_hint')}}</p></div></div>
                <table v-if="records.teams.length" class="r9-table"><thead><tr><th>{{tr('team')}} / {{tr('placement')}}</th><th v-for="k in ['played','won','drawn_games','lost','gf','ga']" :key="k" class="r9-number">{{tr(k)}}</th></tr></thead>
                    <tbody><tr v-for="row in records.teams" :key="row.id"><td><strong>{{row.name}}</strong><span v-if="row.rank!==null" class="fp-badge" :class="{positive:row.rank===1}">{{rankLabel(row.rank)}}</span><small v-else>—</small></td><td v-for="[label,value] in [[tr('matches_played'),row.p],[tr('wins'),row.w],[tr('draws'),row.d],[tr('losses'),row.l],[tr('goals_for'),row.gf],[tr('goals_against'),row.ga]]" :key="label" :data-label="label" class="r9-number">{{value}}</td></tr></tbody></table>
                <p v-else class="r9-empty">{{tr('no_teams')}}</p><p class="r9-muted r9-footnote">{{tr('placement_hint')}}</p>
            </section>
        </template>
        <template v-else-if="tab==='players'&&records">
            <section class="fp-card r9-panel"><div class="r9-head"><div><h2>{{tr('player_statistics')}}</h2><p class="r9-muted">{{tr('player_hint')}}</p></div></div>
                <form class="r9-filters" @submit.prevent="filterPlayers"><label class="fp-field"><span>{{tr('search_player')}}</span><input v-model="search" :placeholder="tr('search_hint')" class="fp-input" maxlength="100"/></label><label class="fp-field"><span>{{tr('team')}}</span><select v-model.number="teamFilter" class="fp-input"><option :value="0">{{tr('all_teams')}}</option><option v-for="t in records.teams" :key="t.id" :value="t.id">{{t.name}}</option></select></label><button class="fp-outline" type="submit"><Search :size="16"/>{{tr('filter')}}</button></form>
                <table v-if="players?.data.length" class="r9-table"><thead><tr><th>{{tr('player')}}</th><th>{{tr('team')}}</th><th class="r9-number">{{tr('apps')}}</th><th class="r9-number">{{tr('goals')}}</th><th class="r9-number">{{tr('yellow')}}</th><th class="r9-number">{{tr('red')}}</th></tr></thead><tbody>
                    <tr v-for="row in players.data" :key="row.id"><td><strong>{{row.name}}</strong><small>#{{row.jersey}} · {{position(row.position)}}</small></td><td :data-label="tr('team')">{{row.team}}</td><td v-for="[label,value] in [[tr('appearances'),row.apps],[tr('goals'),row.goals],[tr('yellow_cards'),row.yellow],[tr('red_cards'),row.red]]" :key="label" :data-label="label" class="r9-number">{{value}}</td></tr>
                </tbody></table>
                <p v-else class="r9-empty">{{tr('no_players')}}</p>
                <div v-if="players&&players.last_page>1" class="r9-pagination"><Link v-if="players.prev_page_url" :href="players.prev_page_url" class="fp-outline">{{tr('previous')}}</Link><span>{{players.current_page}} / {{players.last_page}}</span><Link v-if="players.next_page_url" :href="players.next_page_url" class="fp-outline">{{tr('next')}}</Link></div>
                <div class="fp-alert r9-footnote">{{tr('player_stat_hint')}}</div>
            </section>
        </template>
        <template v-else-if="tab==='awards'">
            <section class="fp-card r9-panel"><div class="r9-head"><div><h2>{{tr(canManage?'award_management':'awards')}}</h2><p class="r9-muted">{{tr('awards_hint')}}</p></div><button v-if="canManage" type="button" class="fp-primary" @click="openForm()"><Plus :size="18"/>{{tr('add_award')}}</button></div>
                <div v-if="!canManage&&!archived" class="fp-alert">{{tr('awards_locked')}}</div>
                <table v-if="awards.length" class="r9-table r9-award-table"><thead><tr><th>{{tr('award')}}</th><th>{{tr('recipient')}}</th><th>{{tr('status')}}</th><th v-if="canManage">{{tr('action')}}</th></tr></thead><tbody>
                    <tr v-for="a in awards" :key="a.id"><td><strong>{{awardName(a)}}</strong><small v-if="a.note">{{a.note}}</small><small v-if="a.withdraw_reason">{{a.withdraw_reason}}</small></td><td :data-label="tr('recipient')">{{a.player_name}} · {{a.team_name}}</td><td :data-label="tr('status')"><span class="fp-badge" :class="{positive:a.status==='published'}">{{tr(a.status)}}</span></td><td v-if="canManage" class="r9-action"><button v-if="['draft','published'].includes(a.status)" type="button" class="fp-outline" @click="openManage(a)">{{tr('manage')}}</button></td></tr>
                </tbody></table><p v-else class="r9-empty">{{tr('no_awards')}}</p>
            </section>
        </template>
    </template>
</div>
<Dialog :open="dialog!==null" @update:open="v=>{if(!v)close()}">
    <DialogContent class="r9-dialog">
        <DialogHeader><DialogTitle>{{dialog==='form'?tr(editing?'edit_draft':'add_award'):dialog==='manage'?tr('manage_award'):tr(action==='withdraw'?'withdraw_award':action==='discard'?'discard_draft':'publish_award')}}</DialogTitle>
        <DialogDescription>{{dialog==='form'?tr('draft_hint'):dialog==='manage'?tr('awards_hint'):tr(action==='withdraw'?'withdraw_confirm':action==='discard'?'discard_hint':'publish_hint')}}</DialogDescription></DialogHeader>
        <template v-if="dialog==='form'"><div class="r9-context">{{competition?.name??tr('season_scope')}} · {{season.name}}</div>
            <form class="r9-form" @submit.prevent="confirmAction('publish_form','form')">
                <label class="fp-field"><span>{{tr('award_name')}}</span><select class="fp-input" v-model="category" required><option value="">{{tr('select_award')}}</option><option v-for="k in categories" :key="k" :value="k">{{tr(k)}}</option></select></label>
                <label v-if="category==='custom'" class="fp-field"><span>{{tr('custom_title')}}</span><input v-model="customTitle" class="fp-input" maxlength="120" required/></label>
                <label class="fp-field"><span>{{tr('choose_recipient')}}</span><input v-model="recipientSearch" class="fp-input" :placeholder="tr('search_hint')"/></label>
                <label class="fp-field"><span>{{tr('recipient')}}</span><select v-model.number="recipient" class="fp-input" required><option :value="0">{{tr('select_recipient')}}</option><option v-for="c in candidateOptions" :key="c.id" :value="c.id">{{c.name}} · {{c.team}} #{{c.jersey}} · {{position(c.position)}}</option></select></label>
                <p v-if="!candidateOptions.length" class="r9-muted">{{tr('no_recipients')}}</p>
                <label class="fp-field"><span>{{tr('note')}}</span><textarea v-model="note" class="fp-input" rows="2" maxlength="500"/></label>
                <div v-if="Object.keys(errors).length" class="fp-alert error" role="alert"><p v-for="(e,k) in errors" :key="k">{{e}}</p></div>
                <div class="r9-dialog-actions"><button type="button" class="fp-outline" :disabled="busy" @click="close">{{tr('cancel')}}</button><button type="button" class="fp-outline" :disabled="busy||!validForm" @click="save(false)">{{tr('save_draft')}}</button><button type="submit" class="fp-primary" :disabled="busy||!validForm">{{tr('publish_award')}}</button></div>
            </form>
        </template>
        <template v-else-if="dialog==='manage'&&managed"><div class="r9-context"><strong>{{awardName(managed)}}</strong><p>{{managed.player_name}} · {{managed.team_name}}</p></div>
            <p v-if="managed.status==='published'" class="r9-muted">{{tr('withdraw_hint')}}</p>
            <div class="r9-dialog-actions"><button v-if="managed.status==='draft'" class="fp-outline" @click="openForm(managed)">{{tr('edit_draft')}}</button><button v-if="managed.status==='draft'" class="fp-outline" @click="confirmAction('discard','manage')">{{tr('discard_draft')}}</button><button v-if="managed.status==='draft'" class="fp-primary" @click="confirmAction('publish','manage')">{{tr('publish_award')}}</button><button v-else class="fp-outline" @click="confirmAction('withdraw','manage')">{{tr('withdraw_award')}}</button></div>
        </template>
        <template v-else-if="dialog==='confirm'"><div class="r9-context"><strong>{{action==='publish_form'?awardTitle:managed?awardName(managed):''}}</strong><p>{{action==='publish_form'?(chosen?.name+' · '+chosen?.team):managed?.player_name+' · '+managed?.team_name}}</p></div>
            <label v-if="action==='withdraw'" class="fp-field"><span>{{tr('reason')}}</span><textarea v-model="reason" class="fp-input" rows="3" maxlength="500" required/></label>
            <div v-if="Object.keys(errors).length" class="fp-alert error" role="alert"><p v-for="(e,k) in errors" :key="k">{{e}}</p></div>
            <div class="r9-dialog-actions"><button class="fp-outline" :disabled="busy" @click="dialog=returnDialog;errors={}">{{tr('back')}}</button><button class="fp-primary" :disabled="busy||(action==='withdraw'&&!reason.trim())" @click="confirm">{{tr('confirm')}}</button></div>
        </template>
    </DialogContent>
</Dialog>
</WorkspaceLayout>
</template>
<style scoped>
.r9{display:grid;gap:16px;min-width:0}.r9-back{justify-self:start}.r9-header,.r9-head,.r9-history-row,.r9-actions,.r9-dialog-actions,.r9-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.r9-header{align-items:flex-end}.r9-header h1{margin:5px 0;font-size:clamp(28px,3.1vw,44px);font-weight:850;font-style:italic;line-height:1.15;letter-spacing:-.8px;color:var(--fp-fg)}.r9-header .fp-eyebrow{font-size:11px;letter-spacing:1.15px;text-transform:uppercase;font-weight:800;color:var(--fp-accent)}:global(html[lang="my"]) .r9-header h1{font-style:normal;line-height:1.4;letter-spacing:0;font-size:clamp(23px,2.6vw,34px)}.r9-header>div,.r9-head>div{min-width:0;overflow-wrap:anywhere}.r9-muted{color:var(--fp-muted);font-size:14px;margin:3px 0 0}.r9-metrics{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.r9-metric{padding:16px;min-width:0}.r9-metric span,.r9-metric small{display:block;color:var(--fp-muted);font-size:12px;overflow-wrap:anywhere}.r9-metric strong{display:block;font-size:28px;line-height:1.25;margin:5px 0}.r9-panel{padding:21px;min-width:0;display:grid;gap:16px}.r9-panel h2{font-size:21px;margin:0}.r9-history-row{padding:13px 0;border-top:1px solid var(--fp-border)}.r9-history-row>div:first-child{min-width:0;flex:1}.r9-history-row strong{font-size:17px;overflow-wrap:anywhere}.r9-actions{justify-content:flex-end}.r9-tabs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px;border:1px solid var(--fp-border);border-radius:9px;background:var(--fp-card);padding:5px}.r9-tabs a{color:var(--fp-muted);padding:11px 8px;border-radius:6px;font-weight:700;text-align:center;overflow-wrap:anywhere}.r9-tabs a.active{background:var(--fp-positive);color:var(--fp-positive-ink)}.r9-champion{background:var(--fp-sidebar);color:#fff;border-radius:10px;padding:21px;display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap}.r9-champion-info{display:flex;gap:14px;align-items:center;min-width:0}.r9-champion-info>div{min-width:0;overflow-wrap:anywhere}.r9-trophy{border:1px solid #ffffff45;width:48px;height:48px;border-radius:8px;display:grid;place-items:center;color:#dce9bc;flex:none}.r9-champion small{display:block;color:#bddbca;font-size:12px}.r9-champion strong{display:block;font-size:26px}.r9-score{text-align:right}.r9-score strong{font-size:22px}.r9-table{width:100%;border-collapse:collapse;font-size:14px;table-layout:auto}.r9-table th{background:var(--fp-bg);color:var(--fp-muted);text-align:left;font-size:12px;padding:12px 11px;font-weight:700}.r9-table td{padding:13px 11px;border-bottom:1px solid var(--fp-border);vertical-align:middle;overflow-wrap:anywhere}.r9-table tr:last-child td{border-bottom:0}.r9-table td:first-child strong,.r9-table td:first-child small{display:block}.r9-table td:first-child .fp-badge{margin-top:5px}.r9-table small{color:var(--fp-muted);font-size:12px}.r9-number{text-align:right!important;font-variant-numeric:tabular-nums}.r9-filters{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr) auto;gap:10px;align-items:end}.r9-empty{text-align:center;color:var(--fp-muted);padding:24px 10px}.r9-footnote{font-size:13px}.r9-pagination{justify-content:flex-end}.r9-context{border:1px solid var(--fp-border);border-radius:8px;padding:12px;background:var(--fp-bg);overflow-wrap:anywhere}.r9-form{display:grid;gap:12px}.r9-dialog{max-height:calc(100dvh - 32px);overflow-y:auto}.r9-dialog-actions{justify-content:flex-end;border-top:1px solid var(--fp-border);padding-top:14px;gap:9px}.r9-dialog-actions button{white-space:normal}.r9 .fp-alert{margin:0;min-width:0}.r9 .fp-alert svg{flex:none}.r9-action{text-align:right}.r9-award-table td:first-child{max-width:320px}
@media(max-width:760px){.r9-panel{padding:15px;gap:12px}.r9-header{align-items:flex-start;flex-direction:column}.r9-metrics{gap:8px}.r9-metric{padding:12px 9px}.r9-metric strong{font-size:21px}.r9-metric span,.r9-metric small{font-size:11px}.r9-head{align-items:flex-start;flex-direction:column}.r9-history-row{align-items:flex-start;flex-direction:column}.r9-actions{justify-content:flex-start}.r9-table,.r9-table tbody,.r9-table tr,.r9-table td{display:block;width:100%}.r9-table thead{display:none}.r9-table tr{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 12px;padding:12px 0;border-bottom:1px solid var(--fp-border)}.r9-table tr:last-child{border-bottom:0}.r9-table td{display:flex;justify-content:space-between;align-items:center;gap:5px;border:0;padding:0;text-align:left!important;min-width:0}.r9-table td:before{content:attr(data-label);color:var(--fp-muted);font-size:11px}.r9-table td:first-child{display:block;grid-column:1/-1}.r9-table td:first-child:before,.r9-table td.r9-action:before{display:none}.r9-award-table td:nth-child(2){grid-column:1/-1;justify-content:flex-start;flex-wrap:wrap}.r9-award-table td:nth-child(3){justify-content:flex-start}.r9-award-table td:nth-child(3):before{display:none}.r9-award-table td.r9-action{justify-content:flex-end}.r9-award-table td:first-child{max-width:none}.r9-filters{grid-template-columns:1fr}.r9-filters button{justify-self:start}.r9-dialog-actions>*{flex:1;min-width:0}.r9-tabs a{font-size:13px}.r9-champion{padding:15px}.r9-champion strong{font-size:22px}}
</style>
