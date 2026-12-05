// @vitest-environment jsdom
import { mount } from '@vue/test-utils';
import { reactive } from 'vue';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    useForm: (data) => reactive({ ...data, errors: {}, processing: false, transform() { return this; }, post: vi.fn(), reset() {} }),
    router: { post: vi.fn() },
    Head: { template: '<span />' },
    usePage: () => reactive({ props: { auth: { user: null } }, url: '/my/leave/monetization' }),
    Link: { template: '<a><slot /></a>' },
}));
vi.mock('../../../resources/js/Layouts/PortalLayout.vue', () => ({ default: { template: '<div><slot /></div>' } }));

const { default: MyMonetization } = await import('../../../resources/js/Pages/Portal/MyMonetization.vue');

const terms = (overrides = {}) => ({ vl: 30, sl: 10, max_days: 25, special_max: 40, used_days: 0, monthly_salary: 22000, daily_rate: 1000, issues: [], regular_issues: [], ...overrides });
const rules = { min_vl: 15, keep_vl: 5, max_days: 30, divisor: 22, reasons: { health: 'Health, medical or hospital needs', education: 'Educational needs' } };
const render = (termsOverrides) => mount(MyMonetization, { props: { terms: terms(termsOverrides), rules, requests: [] }, global: { stubs: { Teleport: true } } });

/**
 * HR-6c self-service: the regular request (VL within the yearly limits) and
 * the special one (50% or more of VL and SL, with a reason).
 */
describe('MyMonetization', () => {
    it('states the regular limits from the rules', () => {
        const wrapper = render();

        expect(wrapper.text()).toContain('with at least 15 days accumulated, keeping 5, up to 30 days a year');
        expect(wrapper.find('#mon-days').attributes('max')).toBe('25');
        expect(wrapper.find('#mon-reason').exists()).toBe(false);
    });

    it('asks for a reason and allows everything for the 50% or more request', async () => {
        const wrapper = render();

        await wrapper.findAll('button').find((button) => button.text() === '50% or more').trigger('click');

        expect(wrapper.find('#mon-reason').exists()).toBe(true);
        expect(wrapper.find('#mon-days').attributes('max')).toBe('40');
        expect(wrapper.text()).toContain('Vacation Leave goes first; Sick Leave only once it is used up');
        expect(wrapper.findAll('#mon-reason option').map((option) => option.text())).toContain('Educational needs');
    });

    it('explains why the regular request is closed and points to the other one', () => {
        const wrapper = render({ max_days: 0, regular_issues: ['You need at least 15 days of Vacation Leave to monetize.'] });

        expect(wrapper.text()).toContain('You need at least 15 days of Vacation Leave to monetize.');
        expect(wrapper.text()).toContain('choose “50% or more”');
        expect(wrapper.find('#mon-days').exists()).toBe(false);
    });
});
