// @vitest-environment jsdom
import { mount } from '@vue/test-utils';
import { reactive } from 'vue';
import { describe, expect, it, vi } from 'vitest';

// Inertia's form, without a server: the editor only reads and writes its fields here.
vi.mock('@inertiajs/vue3', () => ({
    useForm: (data) => reactive({ ...data, errors: {}, processing: false, isDirty: false, transform() { return this; }, put: vi.fn(), post: vi.fn() }),
    router: { on: () => () => {} },
    Link: { template: '<a><slot /></a>' },
}));
vi.mock('@cscro8/ui/Composables/useUnsavedChanges.js', () => ({ useUnsavedChanges: () => {} }));

const { default: SalnEditor } = await import('../../../resources/js/Components/HR/Saln/SalnEditor.vue');

const saln = (statement = {}) => ({
    editable: true,
    status_label: 'Draft',
    reckoning_date: '2025-12-31',
    swears_before_self: false,
    oath_mode: 'regional_director',
    officer_name: '',
    officer_title: '',
    statement,
});
const options = {
    oathModes: [{ value: 'regional_director', label: 'Regional Director' }, { value: 'notary', label: 'Notary' }],
    owners: [{ value: 'declarant', label: 'Declarant' }, { value: 'spouse', label: 'Spouse' }],
    multipleMarriages: false,
};
const render = (statement) => mount(SalnEditor, { props: { saln: saln(statement), options, updateUrl: '/saln/1', generateUrl: '/saln/1/print' } });
const netWorth = (wrapper) => wrapper.text().match(/Net worth \(total assets less total liabilities\)\s*(₱[\d,.-]+|-₱[\d,.]+)/)?.[1];

describe('SalnEditor', () => {
    it('shows saved amounts with separators and two decimals', () => {
        const wrapper = render({ real_properties: [{ owner: 'declarant', description: 'House and lot', kind: 'residential', location: 'Palo', assessed_value: 'N/A', market_value: '1250000', acquisition_year: '2015', acquisition_mode: 'Purchase', acquisition_cost: '980000.5' }] });

        expect(wrapper.get('#rp-market-0').element.value).toBe('1,250,000.00');
        expect(wrapper.get('#rp-cost-0').element.value).toBe('980,000.50');
        expect(wrapper.get('#rp-assessed-0').element.value).toBe('N/A');
    });

    it('groups digits as you type and adds the centavos when you leave the field', async () => {
        const wrapper = render({ real_properties: [{ owner: 'declarant', acquisition_cost: '' }] });
        const cost = wrapper.get('#rp-cost-0');

        await cost.setValue('1250000');
        expect(cost.element.value).toBe('1,250,000');

        await cost.trigger('blur');
        expect(cost.element.value).toBe('1,250,000.00');
    });

    it('works out net worth in centavos: assets less liabilities', () => {
        const wrapper = render({
            real_properties: [{ owner: 'declarant', acquisition_cost: '1,000,000.10' }],
            personal_properties: [{ owner: 'declarant', description: 'Car', acquisition_cost: '500,000.20' }, { owner: 'declarant', description: 'Cash', acquisition_cost: '0.30' }],
            liabilities: [{ owner: 'declarant', nature: 'Housing loan', creditor: 'Pag-IBIG', outstanding_balance: '300,000.15' }],
        });

        // 1,000,000.10 + 500,000.20 + 0.30 − 300,000.15, with no floating-point drift.
        expect(netWorth(wrapper)).toBe('₱1,200,000.45');
    });

    it('shows a negative net worth when liabilities are larger', () => {
        const wrapper = render({ personal_properties: [{ owner: 'declarant', acquisition_cost: '100.00' }], liabilities: [{ owner: 'declarant', outstanding_balance: '250.00' }] });

        expect(netWorth(wrapper)).toMatch(/^-₱150\.00$|^₱-150\.00$/);
    });

    it("works out a child's age as of the reckoning date", async () => {
        const wrapper = render({ children: [{ name: 'Ana', birth_date: '', age: '' }] });

        // Turns 10 on 2026-01-01: still 9 on the reckoning date, 2025-12-31.
        await wrapper.get('#c-born-0').setValue('2016-01-01');
        expect(wrapper.get('#c-age-0').element.value).toBe('9');

        await wrapper.get('#c-born-0').setValue('2015-12-31');
        expect(wrapper.get('#c-age-0').element.value).toBe('10');
    });

    it('files "Not Applicable" unless the spouse is in government', () => {
        expect(render({ spouse: null }).get('#filing-mode').element.value).toBe('not_applicable');
        expect(render({ spouse: { family_name: 'Cruz', first_name: 'Maria', in_government: true } }).get('#filing-mode').element.value).toBe('separate');
    });
});
