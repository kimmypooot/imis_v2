<script setup>
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';

/**
 * Certificates of Employment on HRD's format (the December 2024
 * certificate): A4 on the CSC RO VIII letterhead used by NOSA & NOSI, the
 * "CERTIFICATION" heading, the annual gross compensation table, and at the
 * bottom a free space on the left for the notary and the signatory on the
 * right. The signature space is blank unless the signatory signed in IMIS
 * with their e-signature; otherwise it is signed by hand, or the saved PDF
 * with PNPKI. The page title is HRD's file name, so "Save as PDF"
 * suggests it. No app layout: just the certificates. All wording and
 * figures come from the server.
 */
defineProps({
    certificates: { type: Array, required: true },
    title: { type: String, required: true },
});

// Off when printing on paper that already has the letterhead.
const letterhead = ref(true);
const print = () => window.print();
</script>

<template>
    <Head :title="title" />

    <div class="coe-toolbar">
        <p>
            <strong>{{ certificates.length === 1 ? `Certificate ${certificates[0].control_number}` : `${certificates.length} certificates` }}</strong>.
            Print on A4, margins <em>None</em>, scale 100%. To sign with PNPKI, choose “Save as PDF”.
        </p>
        <label class="coe-check"><input v-model="letterhead" type="checkbox" /> Letterhead</label>
        <button type="button" @click="print">Print</button>
    </div>

    <main class="coe">
        <section
            v-for="certificate in certificates"
            :key="certificate.id"
            class="page"
            :class="{ compact: certificate.rows.length > 24 }"
            :aria-label="`Certificate of Employment, ${certificate.addressee}`"
        >
            <img v-if="letterhead" class="letterhead" src="/images/brand/csc-ro8-letterhead-a4.jpg" alt="" />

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
                            <td class="label" :class="{ long: row.label.length > 44 }">{{ row.label }}</td>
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

                <p class="indent justify issued">Issued this {{ certificate.issued }} at {{ certificate.place }}.</p>

                <!-- Left: free space for the notary's seal and signature. Right: the signatory. -->
                <div class="signing">
                    <div class="notary" aria-hidden="true"></div>
                    <div class="signatory">
                        <img v-if="certificate.signature_url" class="signature" :src="certificate.signature_url" alt="" />
                        <p class="name">{{ certificate.signatory_name }}</p>
                        <p>{{ certificate.signatory_position }}</p>
                        <p>{{ certificate.signatory_office }}</p>
                    </div>
                </div>
            </div>
        </section>
    </main>
</template>

<style scoped>
.coe-toolbar {
    position: sticky; top: 0; z-index: 10;
    display: flex; align-items: center; gap: 1rem;
    padding: 0.6rem 1rem; background: var(--color-surface); border-bottom: 1px solid var(--color-border);
    font: 13px/1.4 system-ui, sans-serif; color: var(--color-text);
}
.coe-toolbar p { flex: 1; margin: 0; }
.coe-check { display: inline-flex; align-items: center; gap: 0.35rem; white-space: nowrap; }
.coe-toolbar button { padding: 0.4rem 1rem; border-radius: 0.375rem; background: var(--color-primary); color: #fff; font-weight: 600; }
.coe { background: var(--color-surface-muted); padding: 0.3in 0; min-height: 100vh; }

/* The sheet: A4. The letterhead's header ends about 56 mm down and its footer starts about 265 mm down. */
.page {
    position: relative; width: 210mm; height: 297mm; margin: 0 auto 0.3in; overflow: hidden;
    background: #fff; color: #000; box-shadow: 0 1px 4px rgb(0 0 0 / 0.25);
    font: 11pt/1.25 Arial, Helvetica, sans-serif;
}
.letterhead { position: absolute; inset: 0; width: 100%; height: 100%; }
.body { position: absolute; top: 58mm; left: 22mm; right: 20mm; }
p { margin: 0; }
.indent { text-indent: 15mm; }
.justify { text-align: justify; }

.heading { margin: 0 0 4mm; text-align: center; font-size: 16pt; font-weight: 700; letter-spacing: 0.32em; }
.further { margin: 3.5mm 0 2.5mm; text-align: center; }

/* The compensation table, as on HRD's certificate (Calibri, ruled). */
.comp {
    width: 100%; border-collapse: collapse; table-layout: fixed;
    font: 10pt/1.15 Calibri, Carlito, 'Segoe UI', Arial, sans-serif;
}
.comp col.peso { width: 4mm; }
.comp col.amount { width: 25mm; }
.comp th, .comp td { border: 0.6pt solid #000; padding: 0.35mm 1.2mm; }
.comp th { font-weight: 400; text-align: center; }
.comp td.sign { border-right: 0; padding-right: 0; }
.comp td.num { border-left: 0; text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
.comp td.label { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.comp td.long { font-size: 8.5pt; }
.comp tfoot td { font-weight: 700; }
/* Many rows: a little tighter, so the page still fits above the footer. */
.compact .comp { font-size: 9pt; }
.compact .comp th, .compact .comp td { padding-top: 0.1mm; padding-bottom: 0.1mm; }

.comp + .indent { margin-top: 4mm; }
.issued { margin-top: 3.5mm; }

.signing { display: grid; grid-template-columns: 1fr 1fr; gap: 10mm; margin-top: 4mm; }
.notary { height: 34mm; }
.signatory { position: relative; padding-top: 12mm; padding-left: 12mm; line-height: 1.2; }
.signatory .name { font-weight: 700; }
/* Over the name, as a pen signature would be. */
.signature { position: absolute; left: 14mm; top: -2mm; max-width: 50mm; max-height: 17mm; }

@media print {
    @page { size: A4; margin: 0; }
    .coe-toolbar { display: none; }
    .coe { background: none; padding: 0; min-height: 0; }
    .page { margin: 0; box-shadow: none; break-after: page; }
    .page:last-child { break-after: auto; }
}
</style>
