<script setup lang="ts">
import { CalendarDays, Megaphone, Trophy, ClipboardCheck, Bell, Check } from '@lucide/vue';
import { computed } from 'vue';
import { usePage,router } from '@inertiajs/vue3';
import { type Notice,useNoticeCenter } from '@/composables/useNoticeCenter';
const {refresh}=useNoticeCenter();
const p=defineProps<{rows:Notice[]}>();
const page=usePage(),tr=(k:string)=>(page.props.noticeCopy as Record<string,string>)?.[k]??k;
const groups=computed(()=>[{key:'today',rows:p.rows.filter(r=>r.today)},{key:'earlier',rows:p.rows.filter(r=>!r.today)}].filter(g=>g.rows.length));
function icon(type:string){return type==='fixture'?Trophy:type==='training'?CalendarDays:type==='announcement'?Megaphone:type==='roster_version'?ClipboardCheck:Bell;}
function open(n:Notice){router.post('/notifications/'+n.id+'/open',{},{onSuccess:()=>void refresh()});}
</script>
<template>
    <div v-if="!rows.length" class="s8-empty">
        <span class="s8-empty-icon"><Check :size="22"/></span><h3>{{tr('all_caught_up')}}</h3><p>{{tr('no_updates')}}</p>
    </div>
    <section v-for="g in groups" :key="g.key" class="s8-group">
        <div class="s8-date">{{tr(g.key)}}</div>
        <button v-for="n in g.rows" :key="n.id" type="button" class="s8-notice-row" :class="{'is-unread':!n.read}" :aria-label="n.title+' · '+tr(n.read?'read':'unread')" @click="open(n)">
            <span class="s8-notice-icon"><component :is="icon(n.type)" :size="19"/></span>
            <span class="s8-notice-copy"><strong>{{n.title}}</strong><span>{{n.context}}</span></span>
            <span class="s8-notice-meta"><time>{{n.time}}</time><span v-if="!n.read" class="s8-dot"></span></span>
        </button>
    </section>
</template>
