<script setup>
import PrintBackButton from '../../Components/UI/PrintBackButton.vue';
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import EmploymentCertificateSheet from '../../Components/HR/EmploymentCertificateSheet.vue';

/**
 * Certificates of Employment for printing, one A4 sheet each
 * (EmploymentCertificateSheet). The signature space is blank unless the
 * signatory signed in IMIS with their e-signature; otherwise it is signed
 * by hand, or the saved PDF with PNPKI. The page title is HRD's file name,
 * so "Save as PDF" suggests it. No app layout: just the certificates.
 */
defineProps({
    certificates: { type: Array, required: true },
    title: { type: String, required: true },
});

// Off when printing on paper that already has the letterhead.
const letterhead = ref(true);
const print = () => window.print();

// Certificates (by id) whose sheet can't fit on one page even at its tightest.
const overflowing = ref(new Set());
const onFit = (id, fits) => {
    const next = new Set(overflowing.value);
    fits ? next.delete(id) : next.add(id);
    overflowing.value = next;
};
</script>

<template>
    <Head :title="title" />
    <PrintBackButton />

    <div class="coe-toolbar">
        <p>
            <strong>{{ certificates.length === 1 ? `Certificate ${certificates[0].control_number}` : `${certificates.length} certificates` }}</strong>.
            Print on A4, margins <em>None</em>, scale 100%. To sign with PNPKI, choose “Save as PDF”.
            <span v-if="overflowing.size" class="coe-warning" role="alert">
                {{ overflowing.size === 1 ? 'One certificate has' : `${overflowing.size} certificates have` }} too many rows to fit on one page: the signatory runs into the footer. Delete it and issue it again with fewer rows.
            </span>
        </p>
        <label class="coe-check"><input v-model="letterhead" type="checkbox" /> Letterhead</label>
        <button type="button" @click="print">Print</button>
    </div>

    <main class="coe">
        <EmploymentCertificateSheet v-for="certificate in certificates" :key="certificate.id" :certificate="certificate" :letterhead="letterhead" @fit="(fits) => onFit(certificate.id, fits)" />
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
.coe-warning { display: block; margin-top: 0.25rem; color: var(--color-danger-fg); font-weight: 600; }
.coe-check { display: inline-flex; align-items: center; gap: 0.35rem; white-space: nowrap; }
.coe-toolbar button { padding: 0.4rem 1rem; border-radius: 0.375rem; background: var(--color-primary); color: #fff; font-weight: 600; }
.coe { display: grid; gap: 0.3in; background: var(--color-surface-muted); padding: 0.3in 0; min-height: 100vh; }

@media print {
    @page { size: A4; margin: 0; }
    .coe-toolbar { display: none; }
    .coe { display: block; background: none; padding: 0; min-height: 0; }
}
</style>
