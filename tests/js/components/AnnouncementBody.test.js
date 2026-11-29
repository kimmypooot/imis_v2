// @vitest-environment jsdom
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import AnnouncementBody from '../../../resources/js/Components/Announcements/AnnouncementBody.vue';

const render = (body) => mount(AnnouncementBody, { props: { body } });

describe('AnnouncementBody', () => {
    it('shows HTML in an announcement as text, never as markup', () => {
        const wrapper = render('Hello <script>alert(1)</script> and <img src=x onerror=alert(1)>');

        expect(wrapper.find('script').exists()).toBe(false);
        expect(wrapper.find('img').exists()).toBe(false);
        expect(wrapper.text()).toContain('<script>alert(1)</script>');
    });

    it('renders a script address as text, not a link', () => {
        const wrapper = render('[click me](javascript:alert(1))');

        expect(wrapper.findAll('a')).toHaveLength(0);
        expect(wrapper.text()).toContain('javascript:alert(1)');
    });

    it('opens outside links in a new tab without handing it the page', () => {
        const link = render('See [the memo](https://csc.gov.ph/memo).').get('a');

        expect(link.attributes('href')).toBe('https://csc.gov.ph/memo');
        expect(link.attributes('target')).toBe('_blank');
        expect(link.attributes('rel')).toBe('noopener noreferrer');
    });

    it('keeps email links in the same tab', () => {
        const link = render('Write to hr@csc.gov.ph').get('a');

        expect(link.attributes('href')).toBe('mailto:hr@csc.gov.ph');
        expect(link.attributes('target')).toBeUndefined();
    });

    it('draws headings with their anchors, lists and emphasis', () => {
        const wrapper = render('## Requirements\n\n- **Valid ID**\n- Two photos');

        // "##" sits one level under the page's own headings.
        expect(wrapper.get('h3').attributes('id')).toBe('section-requirements');
        expect(wrapper.findAll('li')).toHaveLength(2);
        expect(wrapper.get('li strong').text()).toBe('Valid ID');
    });
});
