<?php

namespace App\Support\Privacy;

use App\Support\Settings\Settings;

/**
 * Admin-2: the privacy notice at /privacy (RA 10173, the right to be
 * informed). Written from what IMIS actually does, so it stays true as
 * the system changes: what it holds, why, who can see it (the starter
 * roles and their limits), how it's protected, how long the logs are
 * kept (live from System Settings → Log Retention), and the data subject's
 * rights. Who to contact and any text the office adds come from System
 * Settings → Data Privacy. Update this class when a module starts holding
 * a new kind of personal data.
 */
class PrivacyNotice
{
    /** Bump when the wording below changes in substance. */
    public const UPDATED = '2026-12-08';

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'organization' => Settings::get('organization_name'),
            'updated' => self::UPDATED,
            'sections' => [
                [
                    'title' => 'What IMIS holds about you',
                    'items' => [
                        'Your account: name, username, email, position, office, sex, birthday and photo, and any feedback you send.',
                        'Sign-in history and signed-in devices (time, IP address and browser), the systems you open from the portal, and, if you set them up, fingerprint or face sign-in and push notification registrations. IMIS never receives your fingerprint or face.',
                        'Your employee record: employee and biometric ID numbers, employment status, appointment dates, reassignments, details and designations, and whether you are a solo parent or a person with disability (with the PWD ID number).',
                        'Your Personal Data Sheet (CS Form No. 212), including family, education, eligibility and work history. Identity numbers (such as GSIS, PhilHealth and TIN) and your answers to items 34–40 are encrypted.',
                        'Documents in your 201 file, your plantilla item, Service Record, salary notices (NOSA and NOSI) and Certificates of Employment.',
                        'Your Statements of Assets, Liabilities and Net Worth (SALN), including those of your spouse and children that you declare.',
                        'Your e-signature, if you save one.',
                        'Attendance: biometric punch times (not the fingerprint itself), times you enter with reasons, Daily Time Records, work schedules, flexible work reports, and official business and pass slips.',
                        'Leave: applications, credits, and attachments such as medical certificates, which are health information.',
                        'Learning & Development: trainings attended and their certificates.',
                        'Payroll: pay, deductions, loans and payslips.',
                    ],
                ],
                [
                    'title' => 'Why',
                    'items' => [
                        'To manage your employment in the Commission: appointments, records, attendance, leave, training and pay, as Civil Service, COA and tax rules require.',
                        'To meet your filing of the SALN under RA 6713.',
                        'To give you one sign-in to the regional office\'s systems and to keep them secure.',
                    ],
                ],
                [
                    'title' => 'Who can see it',
                    'items' => [
                        'You can see all of your own records.',
                        'Human Resource Division staff, for the records their role covers.',
                        'Your immediate supervisor or office head: your leave applications they act on, the DTR times they verify, and, for office heads, the employee records of their own office — never your Personal Data Sheet or 201 file.',
                        'Your co-workers: that you are on leave on certain dates (on the leave calendar and dashboard), not the kind of leave.',
                        'The SALN Committee reviews SALNs, the Accountant III sees the payroll to enter withholding tax, and the head of HRD approves payslip requests.',
                        'Anyone who scans the code on a printed DTR or slip sees only whether it is genuine, your name, the period or dates and times, never the reason.',
                        'Top management (the Regional and Assistant Regional Directors): view-only employee records, plantilla, Service Records, training and leave — never your Personal Data Sheet or 201 file — and totals on the Executive Dashboard.',
                        'The Regional Director (or an officer-in-charge) and other signatories, on the printed forms they sign.',
                        'System administrators manage accounts and logs; they see HR records only if also given an HR role.',
                        'When you open another regional office system from IMIS, that system receives your name, username, email, position, office, photo and your role in it, so it can sign you in.',
                        'Connected systems also read a staff directory (such as name, position and office) to name people on their forms. PROCTAD also reads the sex, birthday and mobile number of staff who hold a role in it. The public office directory shows the names and positions of office heads.',
                        'If you apply through the Recruitment Portal, it can read your Personal Data Sheet details and certain 201 file documents (such as your PDS, transcript of records and performance rating). Each read is logged.',
                    ],
                ],
                [
                    'title' => 'How it is protected',
                    'items' => [
                        'Access is by role and permission, and each page checks it again on the server.',
                        'Every time someone other than you opens or prints your HR records, it is logged. You can see who, what and when under "Who Accessed My Record".',
                        'Identity numbers (including the PWD ID), items 34–40 of the PDS, PDS copies submitted before December 2026 and SALNs are encrypted in the database.',
                        'You can see where your account is signed in, and sign those devices out, under Account settings.',
                        'Database backups are kept on the server and downloaded only by Super Administrators, after re-entering their password.',
                    ],
                ],
                [
                    'title' => 'How long it is kept',
                    'items' => [
                        'Your HR records are kept as part of your personnel records; IMIS doesn\'t delete them on its own.',
                        $this->kept('Sign-in history', 'retention_login_history_months'),
                        $this->kept('Records of systems opened from the portal', 'retention_system_access_months'),
                        $this->kept('The log of who accessed your HR records', 'retention_personal_data_access_months'),
                        $this->kept('Read notifications', 'retention_notifications_months'),
                    ],
                ],
                [
                    'title' => 'Your rights',
                    'items' => [
                        'Under the Data Privacy Act of 2012 (RA 10173) you have the right to be informed, to access your data, to object, to have it corrected, to have it erased or blocked when the law allows, to data portability, and to damages.',
                        'Correct your Personal Data Sheet yourself under My Personal Data Sheet; for your employee record, send a request under My Corrections; for other records, ask the Human Resource Division.',
                        'Download a copy of your data under Account settings, "Download my data".',
                        'You may file a complaint with the National Privacy Commission (privacy.gov.ph).',
                    ],
                ],
            ],
            'contact' => [
                'name' => Settings::get('privacy_officer_name') ?: null,
                'email' => Settings::get('privacy_officer_email') ?: null,
            ],
            'extra' => Settings::get('privacy_notice_extra') ?: null,
        ];
    }

    private function kept(string $what, string $setting): string
    {
        $months = (int) Settings::get($setting);

        return $months > 0
            ? "{$what}: {$months} months, then deleted automatically."
            : "{$what}: kept until the office sets a retention period.";
    }
}
