<?php

namespace App\Enums;

/**
 * How settings are grouped on the admin screen. Each group is saved as
 * one form (`PUT /admin/settings/{group}`); the case order is the order
 * the groups appear in.
 */
enum SettingGroup: string
{
    case General = 'general';
    case Portal = 'portal';
    case Contact = 'contact';
    case Privacy = 'privacy';
    case HumanResources = 'human_resources';
    case Security = 'security';
    case Notifications = 'notifications';
    case Backups = 'backups';
    case Retention = 'retention';
    case Executive = 'executive';

    /**
     * Whether System Settings shows and saves this group. Human Resources
     * lives only in HR → HR Settings (`hr_settings.manage`), so it isn't
     * kept in two places.
     */
    public function onSystemSettings(): bool
    {
        return $this !== self::HumanResources;
    }

    public function label(): string
    {
        return match ($this) {
            self::General => 'General',
            self::Portal => 'Portal',
            self::Contact => 'Contact Information',
            self::Privacy => 'Data Privacy',
            self::HumanResources => 'Human Resources',
            self::Security => 'Security',
            self::Notifications => 'Notifications',
            self::Backups => 'Automatic Backups',
            self::Retention => 'Log Retention',
            self::Executive => 'Executive Dashboard',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::General => 'How the system identifies itself.',
            self::Portal => 'What employees see on the portal home and across the application shell.',
            self::Contact => 'How employees can reach the office for help with IMIS.',
            self::Privacy => 'Who answers privacy questions, shown on the privacy notice (RA 10173). The rest of the notice follows what IMIS actually collects and keeps.',
            self::HumanResources => 'What HR documents print, such as who certifies the Service Record, and when "Needs your attention" reminders turn red.',
            self::Security => 'Sign-in, session and password rules for every account. Changes apply from the next request; password rules are checked when a password is next set.',
            self::Notifications => 'How IMIS may reach staff beyond the bell. What each person receives is their own choice in Account → Notification settings.',
            self::Backups => 'The nightly database backup kept on the server, in addition to the backups you download.',
            self::Retention => 'How long logs are kept before the nightly clean-up deletes them. 0 keeps them forever.',
            self::Executive => 'Alerts and the weekly summary for top management. Targets and connected systems are set on the Executive Dashboard\'s own Settings page.',
        };
    }
}
