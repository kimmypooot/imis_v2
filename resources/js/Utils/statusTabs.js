/**
 * Tabs by employment status, for lists of employees (Permanent, Casual,
 * Contract of Service…). `statusTabs` comes from the server in the usual
 * order; only statuses that have someone get a tab, and each tab's badge
 * counts the people still in service.
 *
 * Employees are `{ status_key, separated }`; the tabs are `{ key, label }`.
 */
export function tabsFor(statusTabs, employees) {
    return statusTabs
        .filter((tab) => employees.some((employee) => employee.status_key === tab.key))
        .map((tab) => ({ ...tab, badge: employees.filter((employee) => employee.status_key === tab.key && !employee.separated).length }));
}

/** The tab to open on: the wanted one when it exists, else the first (Permanent when there is one). */
export function openTab(tabs, wanted = 'permanent') {
    return tabs.some((tab) => tab.key === wanted) ? wanted : (tabs[0]?.key ?? wanted);
}
