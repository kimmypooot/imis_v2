<script setup>
/**
 * One Certificate of Employment on A4, on HRD's format (the December 2024
 * certificate): the CSC RO VIII letterhead used by NOSA & NOSI, the
 * "CERTIFICATION" heading, the annual gross compensation table, and at the
 * bottom a free space on the left for the notary and the signatory on the
 * right. Shared by the print page and the preview before issuing, so both
 * look exactly alike. All wording and figures come from the server
 * (EmploymentCertificates::printable()).
 *
 * It always stays on one page. The footer's "Lingkod Bayani" mark only
 * takes the middle of the page, so the text and table must end above it,
 * while the notary's space (left) and the signatory (right) may go lower,
 * beside the mark, down to the footer's rule. The sheet measures itself
 * and tightens step by step until it fits: first the notary's space and
 * the air between rows (HRD's standard 23 rows stop there, at 10.5 pt),
 * then the table's font, all rows together, down to 9 pt. If even the
 * tightest step overflows, it emits `fit` false, so the preview can stop
 * the certificate being issued and the print page can warn.
 */
import { nextTick, onMounted, ref, watch } from 'vue';

const props = defineProps({
    certificate: { type: Object, required: true },
    // Off when printing on paper that already has the letterhead.
    letterhead: { type: Boolean, default: true },
});

const emit = defineEmits(['fit']);

// Tightest last. notary: the free space for the notary's seal; pad: the air above and below each row; font: the table's size.
// HRD's standard 23 rows land on the 10.5 pt step with 23 mm for the notary (measured);
// each row is then about 5 mm tall, as on HRD's own certificate.
const STEPS = [
    { notary: 34, pad: 0.6, font: 10.5 },
    { notary: 28, pad: 0.45, font: 10.5 },
    { notary: 24, pad: 0.35, font: 10.5 },
    { notary: 23, pad: 0.2, font: 10.5 },
    { notary: 23, pad: 0.2, font: 10 },
    { notary: 23, pad: 0.15, font: 9.5 },
    { notary: 22, pad: 0.1, font: 9 },
];
// The letterhead's footer (mm from the top): its middle mark begins about 268 mm down, its rule is at about 278 mm.
const TEXT_LIMIT_MM = 265;
const SIDE_LIMIT_MM = 276;

const page = ref(null);
const issued = ref(null);
const notary = ref(null);
const signatory = ref(null);
const step = ref(0);
const fits = ref(true);

const overflows = () => {
    const box = page.value.getBoundingClientRect();
    const pxPerMm = box.height / 297;
    const bottomMm = (element) => (element.getBoundingClientRect().bottom - box.top) / pxPerMm;

    return bottomMm(issued.value) > TEXT_LIMIT_MM || bottomMm(notary.value) > SIDE_LIMIT_MM || bottomMm(signatory.value) > SIDE_LIMIT_MM;
};

const fit = async () => {
    if (!page.value) return;
    // Measure with the real fonts, not the fallback shown while they load.
    if (document.fonts?.ready) await document.fonts.ready;

    for (let index = 0; index < STEPS.length; index++) {
        step.value = index;
        await nextTick();
        if (!overflows()) break;
    }

    fits.value = !overflows();
    emit('fit', fits.value);
};

onMounted(fit);
watch(() => props.certificate, fit, { deep: true });
</script>

<template>
    <section
        ref="page"
        class="page"
        :style="{ '--notary': `${STEPS[step].notary}mm`, '--pad': `${STEPS[step].pad}mm`, '--table-font': `${STEPS[step].font}pt` }"
        :aria-label="`Certificate of Employment, ${certificate.addressee}`"
    >
        <img v-if="letterhead" class="letterhead" src="/images/brand/csc-ro8-letterhead-a4.jpg" alt="" />
        <p v-if="!fits" class="overflow-note">Too many rows to fit on one page</p>

        <div class="body">
            <h1 class="heading">CERTIFICATION</h1>

            <p class="indent justify">
                <strong>THIS IS TO CERTIFY</strong> that <strong>{{ certificate.addressee }},</strong> is an employee of this Regional Office since
                {{ certificate.since }}, and is presently holding the position of {{ certificate.position }} under {{ certificate.status }} status with
                Salary Grade {{ certificate.salary_grade }} Step {{ certificate.step }}.
            </p>

            <p class="further">This further certifies that {{ certificate.possessive }} annual gross compensation are as follows:</p>

            <table class="comp">
                <colgroup>
                    <col />
                    <col class="peso" />
                    <col class="amount" />
                    <col class="peso" />
                    <col class="amount" />
                </colgroup>
                <thead>
                    <tr>
                        <th></th>
                        <th colspan="2">Monthly</th>
                        <th colspan="2">Annual</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(row, index) in certificate.rows" :key="index">
                        <td class="label">{{ row.label }}</td>
                        <td class="sign">{{ row.monthly !== null ? '₱' : '' }}</td>
                        <td class="num">{{ row.monthly }}</td>
                        <td class="sign">₱</td>
                        <td class="num">{{ row.annual }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr>
                        <td class="label" colspan="3">Annual Gross Compensation</td>
                        <td class="sign">₱</td>
                        <td class="num">{{ certificate.total }}</td>
                    </tr>
                </tfoot>
            </table>

            <p class="indent justify">
                This certification is issued upon the request of <strong>{{ certificate.called }}</strong> {{ certificate.purpose }}.
            </p>

            <p ref="issued" class="indent justify issued">Issued this {{ certificate.issued }} at {{ certificate.place }}.</p>

            <!-- Left: free space for the notary's seal and signature. Right: the signatory. -->
            <div class="signing">
                <div ref="notary" class="notary" aria-hidden="true"></div>
                <div ref="signatory" class="signatory">
                    <img v-if="certificate.signature_url" class="signature" :src="certificate.signature_url" alt="" />
                    <p class="name">{{ certificate.signatory_name }}</p>
                    <p>{{ certificate.signatory_position }}</p>
                    <p v-if="certificate.signatory_office">{{ certificate.signatory_office }}</p>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
/* The sheet: A4, always black on white (also in the dark theme). The letterhead's header ends about 56 mm down and its footer starts about 265 mm down. */
.page {
    position: relative; width: 210mm; height: 297mm; margin: 0 auto; overflow: hidden;
    background: #fff; color: #000; box-shadow: 0 1px 4px rgb(0 0 0 / 0.25);
    font: 11pt/1.25 Aptos, 'Aptos Display', 'Segoe UI', Calibri, Arial, sans-serif;
}
.letterhead { position: absolute; inset: 0; width: 100%; height: 100%; }
.body { position: absolute; top: 58mm; left: 22mm; right: 20mm; }
p { margin: 0; }
.indent { text-indent: 15mm; }
.justify { text-align: justify; }

.heading { margin: 0 0 4mm; text-align: center; font-size: 16pt; font-weight: 700; letter-spacing: 0.32em; }
.further { margin: 3.5mm 0 2.5mm; text-align: center; }

/* The compensation table: ruled, narrower than the text and centred, one font size throughout. */
.comp {
    width: 148mm; margin: 0 auto; border-collapse: collapse; table-layout: fixed;
    font-family: inherit; font-size: var(--table-font, 10.5pt); line-height: 1.2;
}
.comp col.peso { width: 4mm; }
.comp col.amount { width: 23mm; }
.comp th, .comp td { border: 0.6pt solid #000; padding: var(--pad, 0.35mm) 1.2mm; font-size: inherit; }
.comp th { font-weight: 700; text-align: center; }
.comp td.sign { border-right: 0; padding-right: 0; }
.comp td.num { border-left: 0; text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
.comp tfoot td { font-weight: 700; }

.comp + .indent { margin-top: 4mm; }
.issued { margin-top: 3.5mm; }

/* The notary space stays left of the footer mark (which spans about 90-119 mm across), the signatory right of it, so both may sit beside the mark. */
.signing { display: grid; grid-template-columns: 64mm 1fr; gap: 10mm; margin-top: 4mm; }
.notary { height: var(--notary, 34mm); }
.signatory { position: relative; padding-top: 12mm; padding-left: 33mm; line-height: 1.2; }
.signatory .name { font-weight: 700; }
/* Over the name, as a pen signature would be. */
.signature { position: absolute; left: 35mm; top: -2mm; max-width: 50mm; max-height: 17mm; }

/* On screen only: the sheet couldn't fit even at its tightest step. */
.overflow-note {
    position: absolute; z-index: 1; left: 50%; bottom: 36mm; transform: translateX(-50%);
    padding: 1.5mm 4mm; border-radius: 1.5mm;
    border: 1px solid var(--color-danger-border); background: var(--color-danger-bg); color: var(--color-danger-fg);
    font: 600 10pt/1.3 system-ui, sans-serif;
}

@media print {
    .overflow-note { display: none; }
    .page { margin: 0; box-shadow: none; break-after: page; }
    .page:last-child { break-after: auto; }
}
</style>
