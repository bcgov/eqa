<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { ref, computed, watch } from 'vue'
import ManualPaymentForm from '../../Components/ManualPaymentForm.vue'
import ApplicationLocationsSummary from '../../Components/ApplicationLocationsSummary.vue'
import WebsiteComplianceSummary from '../../Components/WebsiteComplianceSummary.vue'
import ApplicationDeadlines from '../../Components/ApplicationDeadlines.vue'
import ApplicationHistory from '../../Components/ApplicationHistory.vue'
import AuditStamp from '../../Components/AuditStamp.vue'
import { affirmations } from '../../applicationAffirmations'

const props = defineProps({
    application: { type: Object, default: () => ({}) },
    invoice: { type: Object, default: null },
    invoices: { type: Array, default: () => [] },
    adminFeeQuote: { type: Object, default: () => ({ amount: 0, description: '' }) },
    defaultChangesDueDate: { type: String, default: '' },
    deadlines: { type: Array, default: () => [] },
    history: { type: Array, default: () => [] },
    campusLocations: { type: Array, default: () => [] },
    previousNames: { type: Array, default: () => [] },
    websiteCompliance: { type: Array, default: () => [] },
})

const page = usePage()
const flash = computed(() => page.props.flash || {})
// "?" help text (Maintenance > Utils), shown as hover hints on the enrolment labels.
const help = computed(() => page.props.settings?.help ?? {})

const stage = computed(() => props.application.workflow_stage || 'draft')

const stageIndex = {
    draft: 0, fee_required: 1, fees_payment: 2, pending_review: 3, under_review: 4, changes_requested: 4,
    application_approval: 5, not_approved: 5, non_approval_reasons: 5, suitability_review: 5,
    admin_fee: 5, admin_fee_paid: 5, appeal_payment: 5, appeal_review: 5, pending_expiry: 5, end: 6,
}
const activeIndex = computed(() => stageIndex[stage.value] ?? 0)
const decisionLabel = computed(() => {
    if (stage.value === 'pending_expiry') return 'Pending Admin Confirm Expiry'
    if (['not_approved', 'non_approval_reasons'].includes(stage.value)) return 'Not Approved'
    if (stage.value === 'suitability_review') return 'Suitability Review'
    if (stage.value === 'application_approval') return 'Application Approval'
    if (stage.value === 'admin_fee') return 'Fee Required'
    if (stage.value === 'admin_fee_paid') return 'Administrative Fee Received'
    if (stage.value === 'appeal_payment') return 'Appeal — Fee Pending'
    if (stage.value === 'appeal_review') return 'Appeal Review'
    if (stage.value === 'end') return (props.application.status || '').startsWith('Approved') ? 'Application Approval' : (props.application.status || 'Declined')
    return 'Decision'
})
const steps = computed(() => [
    'Draft Application', 'Application Fee Required', 'Fee Payment', 'Pending Review',
    stage.value === 'changes_requested' ? 'Additional Information Required' : 'Under Review',
    decisionLabel.value, 'End Process',
])

const notApproved = computed(() => ['Not Approved', 'Declined', 'Expired'].includes(props.application.status))

const reasons = ref(props.application.non_approval_reasons || '')
const changes = ref('')
const changesDueDate = ref(props.defaultChangesDueDate)
const tomorrow = (() => { const d = new Date(); d.setDate(d.getDate() + 1); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10) })()
// Extending: start from the current deadline when it is still ahead, otherwise from the default.
const newDueDate = ref(props.application.changes_due_date && props.application.changes_due_date >= tomorrow ? props.application.changes_due_date : props.defaultChangesDueDate)
const errors = computed(() => page.props.errors || {})
// Application completion deadline (draft / unpaid application fee): starts from the current deadline when still ahead.
const newCompletionDate = ref(props.application.completion_due_date && props.application.completion_due_date >= tomorrow ? props.application.completion_due_date : tomorrow)
watch(() => props.application.completion_due_date, (due) => { if (due && due >= tomorrow) newCompletionDate.value = due })
function confirmExpiry() {
    if (confirm(`Expire ${props.application.reference}? The institution missed its resubmission deadline (${props.application.changes_due_date || '—'}). This closes the application.`)) {
        advance('confirm_expiry')
    }
}
const complianceOrder = ref(false)
const complianceNotes = ref('')
const approval = () => ({ compliance_order: complianceOrder.value, compliance_order_notes: complianceNotes.value })
const feeLabels = { application_new: 'New Application Fee', application_renewal: 'Renewal Application Fee', admin_variable: 'Administrative Fee', appeal: 'Appeal Fee' }
const applicationFeeInvoice = computed(() => props.invoices.find((i) => ['application_new', 'application_renewal'].includes(i.fee_type)) || null)
const adminFeeInvoice = computed(() => props.invoices.find((i) => i.fee_type === 'admin_variable') || null)
const invoicedTotal = computed(() => props.invoices.length
    ? props.invoices.reduce((sum, i) => sum + Number(i.total_charges || 0), 0)
    : props.application.total_due)
const busy = ref(false)

const truthy = (v) => v === true || v === 't' || v === 1 || v === '1'
const money = (v) => (v === null || v === undefined || v === '') ? '$0.00' : '$' + Number(v).toLocaleString('en-CA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const locked = computed(() => stage.value === 'end')
const feeUnpaid = computed(() => ['draft', 'fee_required'].includes(stage.value))
const inputClass = 'mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-slate-500 focus:outline-none'

const a = props.application
// The page is reused after each action, so the edit form follows the saved application; otherwise
// saving would write back stale values (e.g. untick Fees Payment Received after a payment).
const formValues = (a) => ({
    receipt_confirmation: truthy(a.receipt_confirmation),
    fees_payment_received: truthy(a.fees_payment_received),
    ready_for_review: truthy(a.ready_for_review),
    eligibility: a.eligibility ?? '',
    review_completion_date: a.review_completion_date ?? '',
    need_additional_details: truthy(a.need_additional_details),
    suitability_review_date: a.suitability_review_date ?? '',
    resubmission_date: a.resubmission_date ?? '',
    approved_date: a.approved_date ?? '',
    designation_expiry: a.designation_expiry ?? '',
    not_approved_date: a.not_approved_date ?? '',
    appeal_successful: truthy(a.appeal_successful),
    reason_incomplete: truthy(a.reason_incomplete),
    reason_non_payment: truthy(a.reason_non_payment),
    reason_withdrawn: truthy(a.reason_withdrawn),
    reason_not_good_standing: truthy(a.reason_not_good_standing),
    reason_not_meet_eligibility: truthy(a.reason_not_meet_eligibility),
    program_associate_degree: truthy(a.program_associate_degree),
    program_university_transfer: truthy(a.program_university_transfer),
    program_bachelors_degree: truthy(a.program_bachelors_degree),
    program_graduate_degree: truthy(a.program_graduate_degree),
    program_career_training: truthy(a.program_career_training),
    program_language_training: truthy(a.program_language_training),
    program_theological_education: truthy(a.program_theological_education),
    program_trades_apprenticeship: truthy(a.program_trades_apprenticeship),
    media_pamphlet: truthy(a.media_pamphlet),
    media_website: truthy(a.media_website),
    media_brochure: truthy(a.media_brochure),
    media_poster: truthy(a.media_poster),
    media_banner: truthy(a.media_banner),
    media_billboard: truthy(a.media_billboard),
    brand_usage_plan: a.brand_usage_plan ?? '',
    other_logos_trademarks: a.other_logos_trademarks ?? '',
    affiliates_partners: a.affiliates_partners ?? '',
    affirm_policy_manual: truthy(a.affirm_policy_manual),
    affirm_website_compliance: truthy(a.affirm_website_compliance),
    affirm_written_permission: truthy(a.affirm_written_permission),
    affirm_authorized: truthy(a.affirm_authorized),
    representative_signature: a.representative_signature ?? '',
})
const form = useForm(formValues(props.application))
watch(() => props.application, (application) => {
    form.defaults(formValues(application))
    form.reset()
})

const dateFields = ['review_completion_date', 'suitability_review_date', 'resubmission_date', 'approved_date', 'designation_expiry', 'not_approved_date', 'eligibility']

function save() {
    form.transform((data) => {
        const out = { ...data }
        for (const k of dateFields) { if (out[k] === '') out[k] = null }
        return out
    }).put(`/admin/applications/${a.crm_id}`, { preserveScroll: true })
}

function advance(action, extra = {}) {
    busy.value = true
    router.post(`/admin/applications/${props.application.crm_id}/advance`, { action, ...extra }, {
        preserveScroll: true,
        onFinish: () => { busy.value = false },
    })
}

function yesNo(v) {
    if (v === true || v === 1) return 'Yes'
    if (v === false || v === 0) return 'No'
    return '—'
}

const statusClass = computed(() => {
    if (notApproved.value || stage.value === 'pending_expiry') return 'bg-red-100 text-red-700'
    if ((props.application.status || '').startsWith('Approved')) return 'bg-green-100 text-green-700'
    return 'bg-amber-100 text-amber-700'
})
const btn = 'rounded-md px-4 py-2 text-sm font-semibold text-white shadow-sm disabled:opacity-50'
</script>

<template>
    <Head :title="application.reference || 'Application'" />

    <div class="mb-4">
        <Link href="/admin/applications" class="text-sm text-indigo-600 hover:underline">← Applications</Link>
    </div>

    <div v-if="flash.success" class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-700">{{ flash.success }}</div>
    <div v-if="flash.error" class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-700">{{ flash.error }}</div>

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="font-mono text-2xl font-bold text-slate-800">{{ application.reference }}</h1>
            <p class="mt-1 text-sm text-slate-500">
                <Link v-if="application.institution_crm_id" :href="`/admin/institutions/${application.institution_crm_id}`" class="text-indigo-600 hover:underline">{{ application.institution_name }}</Link>
                <span v-else>{{ application.institution_name }}</span>
            </p>
            <AuditStamp :record="application" />
        </div>
        <span class="rounded-full px-3 py-1 text-sm font-semibold" :class="statusClass">{{ application.status || '—' }}</span>
    </div>

    <!-- Approval process (Business Process Flow) -->
    <div class="mt-6 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="mb-4 text-xs font-semibold uppercase tracking-wide text-slate-500">Application Approval Process</h2>
        <ol class="flex flex-wrap items-center gap-2">
            <li v-for="(label, idx) in steps" :key="idx" class="flex items-center gap-2">
                <span class="flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-medium"
                    :class="idx < activeIndex ? 'bg-green-600 text-white' : idx === activeIndex ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-400'">
                    <span class="flex h-4 w-4 items-center justify-center rounded-full text-[10px]" :class="idx < activeIndex ? 'bg-white/30' : 'bg-black/10'">{{ idx + 1 }}</span>
                    {{ label }}
                </span>
                <span v-if="idx < steps.length - 1" class="text-slate-300">→</span>
            </li>
        </ol>
    </div>

    <!-- Re-mounted when the deadlines change, so the date inputs follow the saved values. -->
    <ApplicationDeadlines :key="JSON.stringify(deadlines)" :application-id="application.crm_id" :deadlines="deadlines" />

    <div v-if="invoices.length" class="mt-6 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="mb-3 text-sm font-semibold text-slate-700">Invoices</h2>
        <div v-for="inv in invoices" :key="inv.crm_id" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 py-2 first:border-t-0">
            <p class="text-sm text-slate-500">
                <Link :href="`/admin/invoices/${inv.crm_id}`" class="font-mono text-indigo-600 hover:underline">{{ inv.invoice_number }}</Link>
                · {{ feeLabels[inv.fee_type] || 'Fees' }} · {{ money(inv.total_charges) }}
                <span v-if="inv.due_date"> · due {{ inv.due_date }}</span> ·
                <span class="rounded px-2 py-0.5 text-xs font-medium" :class="inv.invoice_status === 'Paid' ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700'">{{ inv.invoice_status }}</span>
                <Link v-if="inv.payment_under_review" :href="`/admin/invoices/${inv.crm_id}`" class="ml-1 rounded bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700 hover:underline">Online payment needs review</Link>
            </p>
            <a v-if="inv.invoice_status === 'Paid'" :href="`/admin/invoices/${inv.crm_id}/receipt`" class="rounded-md border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">Download Order Receipt</a>
            <p v-if="inv.description" class="w-full whitespace-pre-line text-xs text-slate-500">{{ inv.description }}</p>
        </div>
    </div>

    <div v-if="application.compliance_order" class="mt-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
        <b>Approved under compliance order:</b> {{ application.compliance_order_notes }}
    </div>

    <!-- Action panel: advance the workflow -->
    <div class="mt-6 rounded-lg border-2 border-indigo-100 bg-indigo-50/40 p-5">
        <h2 class="mb-3 text-sm font-semibold text-indigo-900">Next step</h2>

        <div v-if="feeUnpaid" class="mb-4 rounded-md border border-slate-200 bg-white p-3">
            <p class="text-sm text-slate-600">
                The institution must {{ stage === 'draft' ? 'submit the application and pay' : 'pay' }} the application fee by <b>{{ application.completion_due_date || '—' }}</b>, or it expires.
                <span v-if="application.completion_reminder_sent_at" class="text-slate-500">A reminder was emailed on {{ String(application.completion_reminder_sent_at).slice(0, 10) }}.</span>
            </p>
            <form class="mt-2 flex flex-wrap items-end gap-2" @submit.prevent="advance('extend_completion', { completion_due_date: newCompletionDate })">
                <label for="completion-due-date" class="text-sm text-slate-600">Change completion deadline</label>
                <input id="completion-due-date" v-model="newCompletionDate" type="date" :min="tomorrow" required :aria-invalid="!!errors.completion_due_date" :aria-describedby="errors.completion_due_date ? 'completion-due-date-error' : undefined" class="block rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm focus:border-slate-500 focus:outline-none" />
                <button type="submit" :disabled="busy || newCompletionDate === application.completion_due_date" :class="[btn, 'bg-slate-600 hover:bg-slate-700']">Update Deadline</button>
                <span v-if="errors.completion_due_date" id="completion-due-date-error" class="w-full text-xs text-red-600">{{ errors.completion_due_date }}</span>
            </form>
        </div>
        <div v-if="stage === 'draft'">
            <p class="text-sm text-slate-600">The application is a draft. The institution must submit it before the review process begins.</p>
        </div>

        <div v-else-if="stage === 'changes_requested'">
            <p class="mb-3 text-sm text-slate-600">Additional information requested. Waiting for the institution to resubmit by <b>{{ application.changes_due_date || '—' }}</b>.</p>
            <p v-if="application.changes_requested" class="mb-3 whitespace-pre-line rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-600"><b>Information requested:</b> {{ application.changes_requested }}</p>
            <form class="flex flex-wrap items-end gap-2" @submit.prevent="advance('extend_changes', { changes_due_date: newDueDate })">
                <label class="text-sm text-slate-600">Change resubmission deadline
                    <input v-model="newDueDate" type="date" :min="tomorrow" required class="mt-1 block rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm focus:border-slate-500 focus:outline-none" />
                </label>
                <button type="submit" :disabled="busy || newDueDate === application.changes_due_date" :class="[btn, 'bg-slate-600 hover:bg-slate-700']">Update Deadline</button>
                <span v-if="errors.changes_due_date" class="w-full text-xs text-red-600">{{ errors.changes_due_date }}</span>
            </form>
            <p class="mt-2 text-xs text-slate-500">The institution is emailed the new date.</p>
        </div>

        <div v-else-if="stage === 'pending_expiry'">
            <p class="mb-3 text-sm text-red-700">
                The institution did not resubmit by the deadline (<b>{{ application.changes_due_date || '—' }}</b>). Confirm the expiry to close the application,
                or set a new deadline to reopen it for the institution.
            </p>
            <p v-if="application.changes_requested" class="mb-3 whitespace-pre-line rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-600"><b>Changes requested:</b> {{ application.changes_requested }}</p>
            <div class="flex flex-wrap items-end gap-3">
                <button type="button" :disabled="busy" @click="confirmExpiry" :class="[btn, 'bg-red-600 hover:bg-red-700']">Confirm Expiry</button>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="advance('extend_changes', { changes_due_date: newDueDate })">
                    <label class="text-sm text-slate-600">New resubmission deadline
                        <input v-model="newDueDate" type="date" :min="tomorrow" required class="mt-1 block rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm focus:border-slate-500 focus:outline-none" />
                    </label>
                    <button type="submit" :disabled="busy" :class="[btn, 'bg-indigo-600 hover:bg-indigo-700']">Extend Deadline &amp; Reopen</button>
                </form>
                <span v-if="errors.changes_due_date" class="w-full text-xs text-red-600">{{ errors.changes_due_date }}</span>
            </div>
        </div>

        <div v-else-if="stage === 'fee_required'">
            <p class="mb-3 text-sm text-slate-600">
                Waiting for the institution to pay the
                <template v-if="applicationFeeInvoice">{{ feeLabels[applicationFeeInvoice.fee_type] }} ({{ money(applicationFeeInvoice.total_charges) }}, invoice {{ applicationFeeInvoice.invoice_number }})</template>
                <template v-else>application fee</template>.
                An online payment moves the application to Fee Payment automatically.
            </p>
            <p class="mb-3 text-sm text-amber-700">Record a payment only if it was received another way, such as EFT or cheque.</p>
            <ManualPaymentForm label="Record Payment →" :busy="busy" @submit="(p) => advance('record_payment', p)" />
        </div>

        <div v-else-if="stage === 'fees_payment'">
            <p v-if="applicationFeeInvoice" class="mb-3 text-sm text-slate-600">
                The {{ feeLabels[applicationFeeInvoice.fee_type] }} was paid ({{ applicationFeeInvoice.payment_method || 'Express Pay' }}<template v-if="applicationFeeInvoice.payment_received_date"> on {{ applicationFeeInvoice.payment_received_date }}</template>, ref {{ applicationFeeInvoice.transaction_reference || '—' }}). Confirm the payment to move the application to Pending Review.
            </p>
            <p v-if="applicationFeeInvoice?.payment_notes" class="mb-3 whitespace-pre-line rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-600"><b>Payment notes:</b> {{ applicationFeeInvoice.payment_notes }}</p>
            <p v-else class="mb-3 text-sm text-slate-600">The application fee was recorded. Confirm the payment to move the application to Pending Review.</p>
            <button :disabled="busy" @click="advance('confirm_payment')" :class="[btn, 'bg-indigo-600 hover:bg-indigo-700']">Confirm Payment →</button>
        </div>

        <div v-else-if="stage === 'pending_review'">
            <p class="mb-3 text-sm text-slate-600">Fee confirmed. Tick <b>Receipt Confirmation?</b> and <b>Ready to Review?</b> under General, save, then begin the eligibility review.</p>
            <button :disabled="busy" @click="advance('begin_review')" :class="[btn, 'bg-indigo-600 hover:bg-indigo-700']">Begin Review →</button>
        </div>

        <div v-else-if="stage === 'under_review'">
            <p class="mb-3 text-sm text-slate-600">
                Decide the eligibility outcome. Approving invoices the administrative fee of <b>{{ money(adminFeeQuote.amount) }}</b> (status <b>Fee Required</b>);
                the approval, with or without a compliance order, is recorded once the payment is confirmed.
            </p>
            <div class="flex flex-wrap gap-2">
                <button :disabled="busy" @click="advance('eligible')" :class="[btn, 'bg-green-600 hover:bg-green-700']">Eligibility Met — Approve</button>
                <button :disabled="busy" @click="advance('ineligible')" :class="[btn, 'bg-red-600 hover:bg-red-700']">Eligibility Not Met</button>
                <button :disabled="busy" @click="advance('refer_suitability')" :class="[btn, 'bg-amber-500 hover:bg-amber-600']">Refer to Suitability Review</button>
            </div>
            <div class="mt-5 border-t border-indigo-100 pt-4">
                <p class="mb-2 text-sm text-slate-600">Application incomplete? Return it to the institution (status <b>Additional Information Required</b>) and tell them what is missing.</p>
                <textarea v-model="changes" rows="2" placeholder="Information required from the institution…" class="mb-2 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"></textarea>
                <div class="flex flex-wrap items-end gap-2">
                    <label class="text-sm text-slate-600">Resubmit by
                        <input v-model="changesDueDate" type="date" :min="tomorrow" class="mt-1 block rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm focus:border-slate-500 focus:outline-none" />
                    </label>
                    <button :disabled="busy || !changes.trim()" @click="advance('request_changes', { changes, changes_due_date: changesDueDate })" :class="[btn, 'bg-slate-600 hover:bg-slate-700']">Request Additional Information</button>
                </div>
                <p class="mt-1 text-xs text-slate-500">Defaults to the standard timeframe from Maintenance &gt; Utils; change it for this application if needed.</p>
                <p v-if="errors.changes_due_date" class="mt-1 text-xs text-red-600">{{ errors.changes_due_date }}</p>
            </div>
        </div>

        <div v-else-if="stage === 'suitability_review'">
            <p class="mb-3 text-sm text-slate-600">
                Complete the suitability review and record the outcome. Passing invoices the administrative fee of <b>{{ money(adminFeeQuote.amount) }}</b> (status <b>Fee Required</b>).
            </p>
            <div class="flex flex-wrap gap-2">
                <button :disabled="busy" @click="advance('pass')" :class="[btn, 'bg-green-600 hover:bg-green-700']">Suitability Passed — Approve</button>
                <button :disabled="busy" @click="advance('fail')" :class="[btn, 'bg-red-600 hover:bg-red-700']">Suitability Failed — Decline</button>
            </div>
        </div>

        <div v-else-if="stage === 'application_approval'">
            <p class="mb-3 text-sm text-slate-600">
                <template v-if="adminFeeInvoice && adminFeeInvoice.invoice_status === 'Paid'">The administrative fee ({{ money(adminFeeInvoice.total_charges) }}, invoice {{ adminFeeInvoice.invoice_number }}) is paid and confirmed.</template>
                Record the approval decision. Approving designates the institution<template v-if="application.appeal_decision !== 'Overturned'"> and emails the decision</template>.
            </p>
            <div class="mb-4 grid gap-3 sm:grid-cols-2">
                <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" v-model="complianceOrder" class="rounded"> Approve with compliance order</label>
                <label v-if="complianceOrder" class="block text-sm text-slate-700 sm:col-span-2">Compliance order details
                    <textarea v-model="complianceNotes" rows="2" :class="inputClass"></textarea>
                </label>
            </div>
            <button :disabled="busy" @click="advance('approve', approval())" :class="[btn, 'bg-green-600 hover:bg-green-700']">Approve →</button>
        </div>

        <div v-else-if="stage === 'admin_fee'">
            <p class="mb-3 text-sm text-slate-600">
                Fee Required. Waiting for the institution to pay the administrative fee<template v-if="adminFeeInvoice"> ({{ money(adminFeeInvoice.total_charges) }}, invoice {{ adminFeeInvoice.invoice_number }}, due {{ adminFeeInvoice.due_date || '—' }})</template>.
                An online payment moves it to Administrative Fee Received for you to confirm.
            </p>
            <p class="mb-3 text-sm text-amber-700">Record a payment only if it was received another way, such as EFT or cheque.</p>
            <ManualPaymentForm label="Record Payment →" :busy="busy" @submit="(p) => advance('confirm_admin_fee', p)" />
        </div>

        <div v-else-if="stage === 'admin_fee_paid'">
            <p class="mb-3 text-sm text-slate-600">
                The administrative fee was paid<template v-if="adminFeeInvoice"> ({{ money(adminFeeInvoice.total_charges) }}, {{ adminFeeInvoice.payment_method || 'Express Pay' }}<template v-if="adminFeeInvoice.payment_received_date"> on {{ adminFeeInvoice.payment_received_date }}</template>, ref {{ adminFeeInvoice.transaction_reference || '—' }})</template>.
                Confirm the payment to record the approval decision.
            </p>
            <p v-if="adminFeeInvoice?.payment_notes" class="mb-3 whitespace-pre-line rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-600"><b>Payment notes:</b> {{ adminFeeInvoice.payment_notes }}</p>
            <button :disabled="busy" @click="advance('confirm_admin_payment')" :class="[btn, 'bg-indigo-600 hover:bg-indigo-700']">Confirm Payment →</button>
        </div>

        <div v-else-if="stage === 'appeal_payment'">
            <p class="mb-3 text-sm text-slate-600">The institution has started an appeal (Pending Appeal). Waiting for the appeal fee. Confirm a payment received outside Express Pay to start the appeal review.</p>
            <ManualPaymentForm label="Confirm Appeal Fee Payment →" :busy="busy" @submit="(p) => advance('confirm_appeal_fee', p)" />
        </div>

        <div v-else-if="stage === 'appeal_review'">
            <p class="mb-3 text-sm text-slate-600">Appeal fee paid. Record the appeal decision.</p>
            <div class="flex flex-wrap gap-2">
                <button :disabled="busy" @click="advance('appeal_overturn')" :class="[btn, 'bg-green-600 hover:bg-green-700']">Overturned — Go to Approval</button>
                <button :disabled="busy" @click="advance('appeal_uphold')" :class="[btn, 'bg-red-600 hover:bg-red-700']">Upheld — Declined</button>
            </div>
        </div>

        <div v-else-if="stage === 'not_approved'">
            <p class="mb-3 text-sm text-slate-600">Eligibility not met. Record the reasons for non-approval.</p>
            <textarea v-model="reasons" rows="3" placeholder="Reasons for non-approval…" class="mb-3 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"></textarea>
            <button :disabled="busy" @click="advance('record_reasons', { reasons })" :class="[btn, 'bg-indigo-600 hover:bg-indigo-700']">Record Reasons →</button>
        </div>

        <div v-else-if="stage === 'non_approval_reasons'">
            <p class="mb-3 text-sm text-slate-600">Finalize the non-approval decision.</p>
            <button :disabled="busy" @click="advance('finalize')" :class="[btn, 'bg-red-600 hover:bg-red-700']">Finalize Non-Approval →</button>
        </div>

        <div v-else class="flex items-center gap-2 text-sm font-medium text-slate-600">
            <span class="flex h-5 w-5 items-center justify-center rounded-full bg-green-600 text-xs text-white">✓</span>
            Process complete — {{ application.status }}.
        </div>
    </div>

    <ApplicationHistory :events="history" />

    <!-- Editable application details (ministry edits the fields while pending approval) -->
    <form @submit.prevent="save" class="mt-6 space-y-6">
        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-slate-700">General</h2>
                <div class="space-y-2 text-sm text-slate-700">
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.receipt_confirmation" :disabled="locked || feeUnpaid" class="rounded"> Receipt Confirmation?</label>
                    <p v-if="feeUnpaid" class="-mt-1 ml-6 text-xs text-slate-500">Available once the application fee is paid.</p>
                    <p v-if="form.errors.receipt_confirmation" class="-mt-1 ml-6 text-xs text-red-600">{{ form.errors.receipt_confirmation }}</p>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.fees_payment_received" :disabled="locked" class="rounded"> Fees Payment Received?</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.ready_for_review" :disabled="locked" class="rounded"> Ready to Review?</label>
                    <p v-if="truthy(application.sabc_designation)" class="flex items-center gap-2 text-slate-600">
                        <input type="checkbox" checked disabled class="rounded" aria-hidden="true">
                        Institution has SABC Designation <span class="text-xs text-slate-400">(no longer asked; recorded on this older application)</span>
                    </p>
                </div>
            </div>

            <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-slate-700">Review Stages</h2>
                <div class="grid gap-3 text-sm sm:grid-cols-2">
                    <label class="block sm:col-span-2"><span class="text-slate-500">Eligibility Requirement</span>
                        <select v-model="form.eligibility" :disabled="locked" :class="inputClass">
                            <option value="">—</option>
                            <option>Requirements Met</option>
                            <option>Requirements Not Met</option>
                            <option>Suitability Review Needed</option>
                        </select>
                    </label>
                    <label class="block"><span class="text-slate-500">Review Completion Date</span>
                        <input type="date" v-model="form.review_completion_date" :disabled="locked" :class="inputClass" />
                    </label>
                    <label class="block"><span class="text-slate-500">Suitability Review Date</span>
                        <input type="date" v-model="form.suitability_review_date" :disabled="locked" :class="inputClass" />
                    </label>
                    <label class="block"><span class="text-slate-500">Resubmission Date</span>
                        <input type="date" v-model="form.resubmission_date" :disabled="locked" :class="inputClass" />
                    </label>
                    <div class="flex flex-col gap-2 pt-1 sm:col-span-2">
                        <label class="flex items-center gap-2"><input type="checkbox" v-model="form.need_additional_details" :disabled="locked" class="rounded"> Need Additional Details</label>
                    </div>
                </div>
            </div>

            <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-slate-700">Designation Decision</h2>
                <p class="mb-3 text-sm">Current decision:
                    <span class="font-medium" :class="notApproved ? 'text-red-600' : ((application.status || '').startsWith('Approved') ? 'text-green-700' : 'text-slate-500')">{{ notApproved || (application.status || '').startsWith('Approved') ? application.status : '—' }}</span>
                </p>
                <div class="grid gap-3 text-sm sm:grid-cols-2">
                    <label class="block"><span class="text-slate-500">Approved Date</span>
                        <input type="date" v-model="form.approved_date" :disabled="locked" :class="inputClass" />
                    </label>
                    <label class="block"><span class="text-slate-500">Designation Expiry Date</span>
                        <input type="date" v-model="form.designation_expiry" :disabled="locked" :class="inputClass" />
                    </label>
                    <label class="block"><span class="text-slate-500">Not Approved Date</span>
                        <input type="date" v-model="form.not_approved_date" :disabled="locked" :class="inputClass" />
                    </label>
                    <label class="flex items-center gap-2 pt-6"><input type="checkbox" v-model="form.appeal_successful" :disabled="locked" class="rounded"> Appeal Successful</label>
                </div>
            </div>

            <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-slate-700">Non-Approval Reasons</h2>
                <div class="space-y-2 text-sm text-slate-700">
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.reason_incomplete" :disabled="locked" class="rounded"> Incomplete Application</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.reason_non_payment" :disabled="locked" class="rounded"> Non-Payment of Fees</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.reason_withdrawn" :disabled="locked" class="rounded"> Withdrawn</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.reason_not_good_standing" :disabled="locked" class="rounded"> Not in Good Standing</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.reason_not_meet_eligibility" :disabled="locked" class="rounded"> Does Not Meet Eligibility Requirements</label>
                </div>
            </div>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-sm font-semibold text-slate-700">Student Enrolment Information</h2>
            <dl class="grid gap-x-8 text-sm sm:grid-cols-2">
                <div class="flex justify-between border-b border-slate-100 py-2"><dt class="text-slate-500" :title="help.total_enrolment">Total Institution Enrolment</dt><dd class="text-slate-800">{{ application.total_enrolment ?? '—' }}</dd></div>
                <div class="flex justify-between border-b border-slate-100 py-2"><dt class="text-slate-500" :title="help.intl_students_permit">Number of International Students - Study Permit</dt><dd class="text-slate-800">{{ application.intl_students_permit ?? '—' }}</dd></div>
                <div class="flex justify-between border-b border-slate-100 py-2"><dt class="text-slate-500" :title="help.in_person_students">Total Number of In-Person Students</dt><dd class="text-slate-800">{{ application.in_person_students ?? '—' }}</dd></div>
                <div class="flex justify-between border-b border-slate-100 py-2"><dt class="text-slate-500" :title="help.online_students">Total Number of Online Students</dt><dd class="text-slate-800">{{ application.online_students ?? '—' }}</dd></div>
            </dl>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-sm font-semibold text-slate-700">Locations, Address for Service and Previous Names</h2>
            <ApplicationLocationsSummary :application="application" :campus-locations="campusLocations" :previous-names="previousNames" />
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-slate-700">Financials</h2>
                <dl class="divide-y divide-slate-100 text-sm">
                    <div class="flex justify-between py-2"><dt class="text-slate-500">Application Fee</dt><dd class="text-slate-800">{{ money(applicationFeeInvoice ? applicationFeeInvoice.total_charges : application.application_fee) }}</dd></div>
                    <div class="flex justify-between py-2"><dt class="text-slate-500">Total Amount</dt><dd class="font-medium text-slate-800">{{ money(invoicedTotal) }}</dd></div>
                    <div class="flex justify-between py-2"><dt class="text-slate-500">Invoice Number</dt><dd class="text-slate-800">{{ applicationFeeInvoice?.invoice_number || application.invoice_number || '—' }}</dd></div>
                    <div class="flex justify-between py-2"><dt class="text-slate-500">Per Student Fee Payment Enrollment</dt><dd class="text-slate-800">{{ application.per_student_fee_enrolment ?? '—' }}</dd></div>
                </dl>
            </div>

            <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-slate-700">Type of Education Offered</h2>
                <div class="grid grid-cols-1 gap-2 text-sm text-slate-700 sm:grid-cols-2">
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.program_associate_degree" :disabled="locked" class="rounded"> Associate Degree</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.program_career_training" :disabled="locked" class="rounded"> Career Training</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.program_university_transfer" :disabled="locked" class="rounded"> University Transfer</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.program_language_training" :disabled="locked" class="rounded"> Language Training</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.program_bachelors_degree" :disabled="locked" class="rounded"> Bachelors Degree</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.program_theological_education" :disabled="locked" class="rounded"> Theological Education</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.program_graduate_degree" :disabled="locked" class="rounded"> Graduate Degree</label>
                    <label class="flex items-center gap-2"><input type="checkbox" v-model="form.program_trades_apprenticeship" :disabled="locked" class="rounded"> Trades / Apprenticeship Training</label>
                </div>
            </div>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-sm font-semibold text-slate-700">Collaborations and Partnerships</h2>
            <label class="block text-sm"><span class="text-slate-500">Affiliates or Partnership Institutions</span>
                <textarea v-model="form.affiliates_partners" rows="2" :disabled="locked" :class="inputClass"></textarea>
            </label>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-sm font-semibold text-slate-700">EQA Branding</h2>
            <div class="grid gap-4 lg:grid-cols-2">
                <div>
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-400">Media Placements Planned</p>
                    <div class="grid grid-cols-2 gap-2 text-sm text-slate-700">
                        <label class="flex items-center gap-2"><input type="checkbox" v-model="form.media_pamphlet" :disabled="locked" class="rounded"> Pamphlet</label>
                        <label class="flex items-center gap-2"><input type="checkbox" v-model="form.media_poster" :disabled="locked" class="rounded"> Poster</label>
                        <label class="flex items-center gap-2"><input type="checkbox" v-model="form.media_website" :disabled="locked" class="rounded"> Website</label>
                        <label class="flex items-center gap-2"><input type="checkbox" v-model="form.media_banner" :disabled="locked" class="rounded"> Banner</label>
                        <label class="flex items-center gap-2"><input type="checkbox" v-model="form.media_brochure" :disabled="locked" class="rounded"> Brochure</label>
                        <label class="flex items-center gap-2"><input type="checkbox" v-model="form.media_billboard" :disabled="locked" class="rounded"> Billboard / Signage</label>
                    </div>
                </div>
                <div class="space-y-3 text-sm">
                    <label class="block"><span class="text-slate-500">EQA Brand Usage Plan</span>
                        <textarea v-model="form.brand_usage_plan" rows="2" :disabled="locked" :class="inputClass"></textarea>
                    </label>
                    <label class="block"><span class="text-slate-500">Other Logos or Symbols and Trademarks</span>
                        <textarea v-model="form.other_logos_trademarks" rows="2" :disabled="locked" :class="inputClass"></textarea>
                    </label>
                </div>
            </div>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-sm font-semibold text-slate-700">Website Compliance</h2>
            <WebsiteComplianceSummary :sections="websiteCompliance" />
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-sm font-semibold text-slate-700">I have read and understand the conditions of use pertaining to the following:</h2>
            <div class="space-y-3 text-sm text-slate-700">
                <label v-for="[field, parts] in affirmations" :key="field" class="flex items-start gap-2">
                    <input type="checkbox" v-model="form[field]" :disabled="locked" class="mt-0.5 shrink-0 rounded">
                    <span><template v-for="([text, italic], k) in parts" :key="k"><em v-if="italic">{{ text }}</em><template v-else>{{ text }}</template></template></span>
                </label>
            </div>
            <label class="mt-3 block text-sm sm:max-w-sm"><span class="text-slate-500">Institutional Representative Signature</span>
                <input type="text" v-model="form.representative_signature" :disabled="locked" :class="inputClass" />
            </label>
        </div>

        <div v-if="!locked" class="flex items-center gap-3">
            <button type="submit" :disabled="form.processing" class="rounded-md bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">Save Application Details</button>
            <span v-if="form.recentlySuccessful" class="text-sm text-green-600">Saved.</span>
        </div>
        <p v-else class="text-sm text-slate-400">This application's process is complete — fields are locked.</p>
    </form>
</template>