<script setup>
import PrintBackButton from '../../Components/UI/PrintBackButton.vue';
import { computed, onMounted, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import QRCode from 'qrcode';

/**
 * DTR: an Official Business Authorization Slip (OBAS) or a DTR
 * Adjustment/Pass Slip (DTRA/PS), laid out exactly like the legacy IMIS
 * printed them (ROO No. 299, s. 2026) and sized for one A4 sheet with two
 * copies that are cut apart at its centre: an OBAS is printed twice, one
 * copy above the other; a pass slip, one beside the other. Signed by hand and
 * attached to the DTR when it goes to HRD. The QR code opens the validation
 * page. No app layout: just the slip.
 */
const props = defineProps({
    slip: { type: Object, required: true },
});

const logo = computed(() => usePage().props.branding?.logo);
const isObas = computed(() => props.slip.type === 'obas');
const copies = [1, 2];

// Where the out and in times go on the pass slip: AM, PM or evening.
const period = (time) => {
    const hour = (Number(String(time).match(/^(\d+)/)?.[1] ?? 0) % 12) + (/PM$/i.test(time) ? 12 : 0);

    return hour < 12 ? 'am' : hour < 18 ? 'pm' : 'evening';
};
const outPeriod = computed(() => period(props.slip.time_from));
const inPeriod = computed(() => period(props.slip.time_to));

const qr = ref('');
onMounted(async () => {
    try {
        qr.value = await QRCode.toString(props.slip.verify_url, { type: 'svg', margin: 0, errorCorrectionLevel: 'M' });
    } catch {
        qr.value = '';
    }
});

const print = () => window.print();
</script>

<template>
    <Head :title="`${slip.type_label} ${slip.control_number}`" />
    <PrintBackButton />

    <div class="slip-toolbar">
        <p>
            <strong>{{ slip.type_label }}</strong> — {{ slip.control_number }}. Prints two copies on one A4 sheet
            ({{ isObas ? 'one above the other' : 'side by side' }}); cut it at the centre. Sign both by hand and attach the signed copy to your DTR when you submit it to HRD.
            In the print dialog choose A4, Scale 100% (“Default”) and Margins “None”.
        </p>
        <button type="button" @click="print">Print / Save as PDF</button>
    </div>

    <div class="stage">
        <div class="sheet" :class="isObas ? 'stacked' : 'beside'">
            <section v-for="copy in copies" :key="copy" class="half" :aria-label="`Copy ${copy}`">
                <!-- OBAS -->
                <div v-if="isObas" class="obas">
                    <table class="tbl">
                        <colgroup><col style="width: 15%" /><col style="width: 43%" /><col style="width: 19%" /><col style="width: 23%" /></colgroup>
                        <tbody>
                            <tr>
                                <th>Office/ Agency</th>
                                <td class="office">{{ slip.office }}</td>
                                <th>Date of Application</th>
                                <td>{{ slip.filed_on }}</td>
                            </tr>
                            <tr>
                                <th colspan="2">Reason/ Purpose</th>
                                <th>Control No</th>
                                <td>{{ slip.control_number }}</td>
                            </tr>
                            <tr>
                                <td colspan="2" rowspan="4" class="purpose">{{ slip.purpose }}</td>
                                <th colspan="2">Inclusive Dates</th>
                            </tr>
                            <tr><td colspan="2" class="center">{{ slip.dates }}</td></tr>
                            <tr><th colspan="2">Inclusive Time</th></tr>
                            <tr><td colspan="2" class="center">{{ slip.time_label }}</td></tr>
                        </tbody>
                    </table>
                    <table class="tbl signs">
                        <colgroup><col style="width: 52%" /><col style="width: 48%" /></colgroup>
                        <thead>
                            <tr><th class="center">REQUESTED BY</th><th class="center">APPROVED BY</th></tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="signer"><strong>{{ slip.employee_name }}</strong><br /><span class="pos">{{ slip.employee_position }}</span></td>
                                <td class="signer"><strong>{{ slip.approver_name }}</strong><br /><span class="pos">{{ slip.approver_position }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="foot">
                        <p>This is a system generated document.<br />Date Printed: {{ slip.printed_at }}</p>
                        <div class="qr"><span v-html="qr" aria-hidden="true" /><p>Use this QRCode to validate the authenticity of this document.</p></div>
                    </div>
                </div>

                <!-- DTRA/PS -->
                <div v-else class="pass">
                    <div class="box">
                        <div class="head">
                            <img v-if="logo" :src="logo" alt="" class="logo" />
                            <div>
                                <p class="agency">CIVIL SERVICE COMMISSION</p>
                                <p class="title">DAILY TIME RECORD ADJUSTMENT/PASS SLIP (DTRA/PS)</p>
                            </div>
                        </div>
                        <div class="cells two"><p class="cell"><strong>Control No.: {{ slip.control_number }}</strong></p><p class="cell"><strong>Employee No.: {{ slip.employee_number }}</strong></p></div>
                        <div class="cells name">
                            <p class="cell small"><span class="lab">Name:</span><span>{{ slip.employee_name }}</span></p>
                            <p class="cell small"><span class="lab">Date/Time of Filing</span><span>{{ slip.filed_at }}</span></p>
                        </div>
                        <p class="band">Details of DTR Adjustment</p>
                        <table class="times">
                            <thead>
                                <tr><th rowspan="2" class="dates">Date(s)</th><th colspan="2">AM</th><th colspan="2">PM</th><th colspan="2">EVENING</th></tr>
                                <tr><th>OUT</th><th>IN</th><th>OUT</th><th>IN</th><th>OUT</th><th>IN</th></tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="dates">{{ slip.dates_short }}</td>
                                    <td>{{ outPeriod === 'am' ? slip.time_from : '' }}</td><td>{{ inPeriod === 'am' ? slip.time_to : '' }}</td>
                                    <td>{{ outPeriod === 'pm' ? slip.time_from : '' }}</td><td>{{ inPeriod === 'pm' ? slip.time_to : '' }}</td>
                                    <td>{{ outPeriod === 'evening' ? slip.time_from : '' }}</td><td>{{ inPeriod === 'evening' ? slip.time_to : '' }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="reason-block">
                            <p class="reason-title">Reason for Adjustment</p>
                            <p class="checks">
                                <span><i class="cb" :class="{ on: slip.is_official }" /> On Official Business</span>
                                <span><i class="cb" :class="{ on: !slip.is_official }" /> Pass Slip Personal</span>
                            </p>
                            <div class="cols">
                                <div class="office-col"><p class="value">{{ slip.destination }}</p><p class="under">Name of Office</p></div>
                                <div class="reason-col"><p>Reason :</p><p class="value">{{ slip.purpose }}</p></div>
                            </div>
                        </div>
                        <div class="cols sign-row">
                            <div class="emp"><p class="under">Employee Signature</p></div>
                            <div class="approver"><p class="small-left">Approved by:</p><p class="approver-name"><strong>{{ slip.approver_name }}</strong></p><p class="approver-pos">{{ slip.approver_position }}</p></div>
                        </div>
                        <p class="band guard">To be filled-up by the Security Guard on Duty</p>
                        <div class="cols guard-row">
                            <div><p class="small-left">Time Out: <span class="blank" /></p><p class="under">Signature over printed name</p><p class="small-left">Date:</p></div>
                            <div><p class="small-left">Time In: <span class="blank" /></p><p class="under">Signature over printed name</p><p class="small-left">Date:</p></div>
                        </div>
                    </div>
                    <div class="foot">
                        <p>Date Printed: {{ slip.printed_at }}</p>
                        <div class="qr"><span v-html="qr" aria-hidden="true" /><p>Use this QRCode to validate the authenticity of this document.</p></div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>

<style scoped>
.slip-toolbar {
    position: sticky; top: 0; z-index: 10; display: flex; align-items: center; justify-content: space-between; gap: 1rem;
    padding: 0.6rem 1rem; background: var(--color-surface); border-bottom: 1px solid var(--color-border);
    font: 13px/1.4 system-ui, sans-serif; color: var(--color-text);
}
.slip-toolbar button { padding: 0.4rem 1rem; border-radius: 0.375rem; font-weight: 600; background: var(--color-primary); color: #fff; white-space: nowrap; }
.stage { background: var(--color-surface-muted); padding: 0.3in 0; overflow-x: auto; }

/* One A4 sheet, black on white like the printed slip. The two copies share it and are cut apart at its centre. */
.sheet {
    position: relative; width: 210mm; height: 297mm; margin: 0 auto; box-sizing: border-box; background: #fff; color: #000;
    font: 8.5pt/1.25 Arial, Helvetica, sans-serif; box-shadow: 0 1px 4px rgb(0 0 0 / 0.15);
}
.sheet.stacked { display: grid; grid-template-rows: 1fr 1fr; }
.sheet.beside { display: grid; grid-template-columns: 1fr 1fr; }
/* The cut guide: on screen only. */
.sheet::after { content: ''; position: absolute; pointer-events: none; border: 0 dashed #bbb; }
.sheet.stacked::after { left: 0; right: 0; top: 50%; border-top-width: 1px; }
.sheet.beside::after { top: 0; bottom: 0; left: 50%; border-left-width: 1px; }
.half { box-sizing: border-box; overflow: hidden; }
.stacked .half { padding: 14mm 14mm 0; }
.beside .half { padding: 14mm 6mm 0; display: flex; justify-content: center; }
p { margin: 0; }
.center { text-align: center !important; }

/* OBAS */
.obas { width: 100%; }
.tbl { width: 100%; border-collapse: collapse; table-layout: fixed; }
.tbl th, .tbl td { border: 1px solid #000; padding: 2px 5px; vertical-align: middle; text-align: left; font-size: 7.5pt; }
.tbl th { background: #ebebeb; font-weight: 700; }
.tbl .office { font-size: 7.5pt; line-height: 1.1; }
.tbl .purpose { height: 0.85in; vertical-align: top; }
.signs { margin-top: 0; border-top: 0; }
.signs thead th { text-align: center; border-top: 0; }
/* A signatory's position is 2px smaller than the name above it. */
.signer .pos { font-size: 6pt; }
.signer { height: 0.5in; text-align: center !important; vertical-align: bottom !important; }
.foot { display: flex; justify-content: space-between; align-items: flex-start; margin-top: 3px; font-size: 6.5pt; }
.qr { width: 0.95in; text-align: center; }
.qr :deep(svg) { width: 0.6in; height: 0.6in; display: block; margin: 0 auto; }
.qr p { font-size: 5pt; line-height: 1.15; margin-top: 2px; }

/* DTRA/PS */
.pass { width: 3.65in; }
.pass .box { border: 1px solid #000; }
.pass .head { display: flex; align-items: center; gap: 4px; padding: 2px 3px; border-bottom: 1px solid #000; }
.pass .logo { height: 0.45in; width: auto; }
.pass .agency { font-size: 10.5pt; }
.pass .title { font-size: 6pt; font-weight: 700; margin-top: 3px; }
.cells { display: grid; border-bottom: 1px solid #000; }
.cells.two, .cells.name { grid-template-columns: 1.4fr 1fr; }
.cells .cell { display: flex; flex-direction: column; justify-content: center; padding: 2px 3px; font-size: 7pt; min-height: 0.2in; }
.cells .cell + .cell { border-left: 1px solid #000; }
.cells .small { font-size: 6.5pt; line-height: 1.3; }
.cells .small .lab { font-size: 6pt; }
.band { display: flex; align-items: center; justify-content: center; min-height: 0.17in; text-align: center; font-weight: 700; font-size: 7pt; padding: 1px 0; border-bottom: 1px solid #000; }
.times { width: 100%; border-collapse: collapse; table-layout: fixed; border-bottom: 1px solid #000; }
.times th, .times td { border: 1px solid #000; border-top: 0; border-bottom: 0; text-align: center; vertical-align: middle; font-size: 6pt; font-weight: 700; padding: 0 1px; }
.times td { font-weight: 400; height: 0.17in; border-top: 1px solid #000; }
.times .dates { width: 24%; border-left: 0; }
/* The box already draws the outer edges: no second line down either side. */
.times th:last-child, .times td:last-child { border-right: 0; }
.times thead tr:first-child th { border-top: 0; }
.times thead tr:last-child th { border-top: 1px solid #000; }
.reason-block { border-bottom: 1px solid #000; padding: 3px 5px 4px; }
.reason-title { font-size: 7pt; margin-left: 6px; }
.checks { display: grid; grid-template-columns: 1fr 1fr; font-size: 7pt; margin: 5px 0 6px; }
.checks span { display: flex; align-items: center; justify-content: center; gap: 4px; line-height: 1; }
.cb { display: inline-block; flex: none; width: 8px; height: 8px; border: 1px solid #000; }
.cb.on { background: #000; }
.cols { display: grid; grid-template-columns: 1fr 1fr; }
.office-col, .reason-col { text-align: center; font-size: 7pt; padding: 0 3px; }
.office-col .value { border-bottom: 1px solid #000; margin: 6px 4px 0; font-weight: 400; text-transform: none; }
.under { font-size: 6.5pt; text-align: center; margin-top: 1px; }
.reason-col .value { margin-top: 5px; }
.sign-row { border-bottom: 1px solid #000; min-height: 0.7in; }
.sign-row .emp { border-right: 1px solid #000; display: flex; align-items: flex-end; justify-content: center; padding: 0 6px 3px; }
.sign-row .emp .under { border-top: 1px solid #000; width: 100%; padding-top: 1px; font-size: 7pt; }
.approver { display: flex; flex-direction: column; padding: 1px 3px 3px; text-align: center; font-size: 7pt; }
.small-left { text-align: left; font-size: 6.5pt; }
.approver-name { margin-top: auto; }
.approver-pos { font-size: 5.5pt; }
.guard { border-top: 0; }
.guard-row > div { padding: 2px 3px; font-size: 6.5pt; min-height: 0.7in; position: relative; }
.guard-row > div + div { border-left: 1px solid #000; }
.guard-row .blank { display: inline-block; width: 0.9in; border-bottom: 1px solid #000; vertical-align: bottom; }
.guard-row .under { border-top: 1px solid #000; margin: 0.28in 2px 2px; padding-top: 1px; }

@media print {
    .slip-toolbar { display: none; }
    .stage { background: #fff; padding: 0; overflow: visible; }
    .sheet { box-shadow: none; margin: 0; }
    .sheet::after { display: none; }
}
</style>

<style>
@page { size: A4 portrait; margin: 0; }
@media print {
    html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; }
}
</style>
