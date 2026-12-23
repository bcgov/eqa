<script setup>
import { auditTime } from '../audit'

defineProps({
    events: { type: Array, default: () => [] },
})

const changeLabels = {
    receipt_confirmation: 'Receipt Confirmation?',
    ready_for_review: 'Ready to Review?',
    fees_payment_received: 'Fees Payment Received?',
    completion_due_date: 'Completion deadline',
    changes_due_date: 'Resubmission deadline',
    appeal_deadline: 'Appeal deadline',
}

const value = (v) => (v === true ? 'Yes' : v === false ? 'No' : v || '(none)')

function changes(e) {
    if (!e.changes) return []
    try {
        return Object.entries(JSON.parse(e.changes)).map(([key, [from, to]]) => `${changeLabels[key] || key}: ${value(from)} → ${value(to)}`)
    } catch {
        return []
    }
}

function step(e) {
    if (e.from_status && e.to_status) return `${e.from_status} → ${e.to_status}`
    return e.to_status || ''
}
</script>

<template>
    <section class="mt-6 rounded-lg border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="history-heading">
        <h2 id="history-heading" class="text-sm font-semibold text-slate-700">Application History</h2>
        <p class="mt-1 text-xs text-slate-500">Who took each step: status changes, step checks and deadline changes, including those made by the institution and the scheduled jobs.</p>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="py-2 pr-4">When (Pacific)</th>
                        <th scope="col" class="py-2 pr-4">By</th>
                        <th scope="col" class="py-2 pr-4">Action</th>
                        <th scope="col" class="py-2">Status / changes</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 align-top">
                    <tr v-for="e in events" :key="e.id">
                        <td class="whitespace-nowrap py-2 pr-4 text-xs text-slate-600">{{ auditTime(e.created_at) }}</td>
                        <td class="py-2 pr-4 text-slate-800">{{ e.actor }}</td>
                        <td class="py-2 pr-4 text-slate-700">{{ e.action || (e.to_status ? 'Status changed' : 'Updated') }}</td>
                        <td class="py-2 text-xs text-slate-600">
                            <span v-if="step(e)" class="font-medium text-slate-800">{{ step(e) }}</span>
                            <span v-for="c in changes(e)" :key="c" class="block">{{ c }}</span>
                        </td>
                    </tr>
                    <tr v-if="events.length === 0">
                        <td colspan="4" class="py-4 text-center text-xs text-slate-400">No history recorded yet. Steps taken before history was recorded (including the CRM migration) are not listed.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
