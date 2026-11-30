import { describe, expect, it } from 'vitest';
import { previewAccess } from '../../resources/js/Utils/accessPreview.js';

const pagesIn = (preview, area) => preview.areas.find((entry) => entry.area === area)?.pages.map((page) => page.href) ?? [];

describe('permission preview', () => {
    it('shows nothing for no permissions', () => {
        expect(previewAccess([])).toEqual({ areas: [], other: [], superAdmin: false });
    });

    it('opens the pages a permission belongs to, in the right area', () => {
        const preview = previewAccess(['users.view']);

        expect(pagesIn(preview, 'Administration area')).toContain('/users');
        expect(pagesIn(preview, 'Human Resources area')).toEqual([]);
        expect(preview.other).toEqual([]);
    });

    it('opens the HR area only with an HR permission, and only its pages', () => {
        const preview = previewAccess(['employees.view']);

        expect(pagesIn(preview, 'Human Resources area')).toContain('/admin/hr/age-and-service');
        expect(pagesIn(preview, 'Human Resources area')).not.toContain('/admin/hr/readiness');
    });

    it('lists permissions that open no page of their own by their display name', () => {
        const preview = previewAccess(['users.view', 'zz.approve'], { labels: { 'zz.approve': 'Approve something' } });

        expect(preview.other).toEqual(['Approve something']);
    });

    it('opens every page for a Super Administrator', () => {
        const preview = previewAccess([], { superAdmin: true });

        expect(pagesIn(preview, 'Administration area')).toContain('/users');
        expect(pagesIn(preview, 'Human Resources area')).toContain('/admin/hr/readiness');
        expect(preview.superAdmin).toBe(true);
        expect(preview.other).toEqual([]);
    });
});
