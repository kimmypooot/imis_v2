<?php

/*
 * The HR process flowcharts (/guide/processes). Plain data: edit the wording
 * here, never in a Vue component. Each step is [lane, text]; the "IMIS",
 * "Leave module" and "DTR module" lanes are drawn as system steps. An
 * optional third value `true` highlights the arrow into that step.
 */
return [
    'groups' => [
        ['title' => 'Hiring and onboarding', 'flows' => [
            ['title' => 'Filling a vacant position', 'steps' => [['IMIS', 'Vacant plantilla items go to the Recruitment Portal'], ['Recruitment', 'Screening and selection happen there'], ['IMIS', 'The selection returns as pending on the item'], ['HRD', 'Appoints the person on the plantilla item'], ['IMIS', 'Position follows the item and the Service Record gains a line']]],
            ['title' => 'New account and employee record', 'steps' => [['Administrator', 'Creates the account, with employment status'], ['HRD', 'Sets up the employee record, biometric ID and work schedule'], ['Employee', 'Signs in, changes the password, saves an e-signature'], ['Employee', 'Fills in the PDS']], 'note' => 'Job Order, Contract of Service, casual and contractual staff get a designation instead of a plantilla item.'],
        ]],
        ['title' => 'Employee records', 'flows' => [
            ['title' => 'Personal Data Sheet (CS Form 212)', 'steps' => [['Employee', 'Fills in each section'], ['Employee', 'Signs and submits'], ['HRD', 'Checks it, then verifies or returns with remarks'], ['IMIS', 'Verified copy is filed in the 201 File']], 'note' => 'A returned PDS is fixed and signed again.'],
            ['title' => 'Record correction', 'steps' => [['Employee', 'Asks for a correction and says why'], ['HRD', 'Approves or rejects with a reason'], ['IMIS', 'Updates the record if approved and notifies the employee']]],
            ['title' => 'Reassignment, detail or designation', 'steps' => [['Regional Director', 'Issues the office order'], ['HRD', 'Records the movement in IMIS'], ['IMIS', 'Keeps the history and splits the DTR by office served']]],
            ['title' => 'SALN', 'steps' => [['Employee', 'Encodes it, prints it and signs every page'], ['HRD', 'Receives the hard copy'], ['SALN Committee', 'Clears it or returns it'], ['Regional Director', 'Administers the oath'], ['Employee', 'Uploads the signed scan (or HRD files it)'], ['IMIS', 'Files it in the 201 File']]],
        ]],
        ['title' => 'Time and attendance', 'flows' => [
            ['title' => 'Daily Time Record', 'steps' => [['HRD', 'Uploads the month\'s biometric log'], ['Employee', 'Enters missed times with a reason, if any'], ['Supervisor', 'Verifies the entered times'], ['Employee', 'Generates the DTR, which locks it'], ['Employee', 'Prints, signs by hand and submits to HRD']], 'note' => 'Due by the 5th calendar day of the next month (ROO No. 299, s. 2026), unless HRD sets another day. HRD can unlock a DTR with a reason.'],
            ['title' => 'OB slip and pass slip', 'steps' => [['Employee', 'Files the slip before going out, then prints it'], ['Approver', 'Signs the slip'], ['Security guard', 'Records time out and in on a pass slip'], ['Employee', 'Attaches the signed slip to the DTR'], ['HRD', 'Verifies it and records the guard\'s times'], ['IMIS', 'Counts it in the DTR']], 'note' => 'Official business is time rendered. A personal pass slip is undertime, except the lunch hour.'],
            ['title' => 'Flexible work', 'steps' => [['Employee', 'Requests an arrangement'], ['HRD', 'Approves or rejects it'], ['Employee', 'Files weekly reports while it is in effect'], ['HRD', 'Acknowledges each report']]],
        ]],
        ['title' => 'Leave', 'flows' => [
            ['title' => 'Leave application (CS Form No. 6)', 'steps' => [['Employee', 'Files in IMIS and prints the form'], ['IMIS', 'Holds the credits'], ['Supervisor', 'Signs the recommendation on paper'], ['HRD', 'Certifies the credits on paper'], ['Head / OIC', 'Approves or disapproves on paper'], ['HRD', 'Records the decision and attaches the scan'], ['IMIS', 'Charges credits if approved and updates the DTR']]],
            ['title' => 'Cancelling or recalling a leave', 'steps' => [['Employee', 'Cancels before a decision, or asks to cancel an approved leave'], ['HRD', 'Decides the request, or recalls the leave'], ['IMIS', 'Returns the credits from the chosen date']]],
            ['title' => 'Compensatory time off', 'steps' => [['HRD', 'Encodes the hours from the signed certificate'], ['IMIS', 'Adds them to the leave card'], ['Employee', 'Files leave against the balance'], ['IMIS', 'Lapses what is unused on its expiry date']]],
            ['title' => 'Leave monetization', 'steps' => [['Employee', 'Files the request'], ['HRD', 'Approves or rejects it'], ['HRD', 'Marks it released once paid']]],
        ]],
        ['title' => 'How leave and your DTR connect', 'flows' => [
            ['title' => 'Approved leave appears on the DTR', 'steps' => [['Employee', 'Files leave and has the form signed'], ['HRD', 'Records the approval'], ['Leave module', 'Charges the credits'], ['DTR module', 'Shows the day as leave', true]]],
            ['title' => 'Late and undertime are charged to leave', 'steps' => [['Employee', 'Enters missed times, if any'], ['Supervisor', 'Verifies the entered days'], ['DTR module', 'Totals late and undertime and converts them to days'], ['HRD', 'Reviews and posts the charge after the month ends'], ['Leave module', 'Deducts Vacation Leave; any shortfall is without pay', true]]],
        ]],
        ['title' => 'Pay', 'flows' => [
            ['title' => 'Monthly payroll', 'steps' => [['HRD', 'Drafts it from plantilla, pay profiles and loans'], ['HRD', 'Adjusts lines and submits it'], ['Accountant III', 'Enters withholding tax and returns it'], ['HRD', 'Finalizes it'], ['Accounting', 'Releases pay at month end']]],
            ['title' => 'Requesting a payslip', 'steps' => [['Employee', 'Requests a finalized month'], ['Head of HRD', 'Approves or rejects'], ['Employee', 'Views and prints the payslip']]],
            ['title' => 'Salary adjustment and step increment (NOSA and NOSI)', 'steps' => [['IMIS', 'Generates notices from the plantilla and salary schedule'], ['HRD', 'Prints them'], ['Regional Director', 'Signs by hand or PNPKI'], ['HRD', 'Files the signed copy in the 201 File']], 'note' => 'The Director III is the alternate signatory. Directors\' notices come from the Central Office.'],
        ]],
        ['title' => 'Learning and certificates', 'flows' => [
            ['title' => 'Learning and Development', 'steps' => [['Employee', 'Logs a training with its certificate'], ['HRD', 'Approves or rejects it'], ['IMIS', 'Locks approved entries and counts them in reports']]],
            ['title' => 'Certificate of Employment', 'steps' => [['Employee', 'Asks HRD, outside IMIS'], ['HRD', 'Prepares it with annual compensation'], ['Head of HRD', 'Signs it'], ['Notary', 'Notarizes it if needed']]],
        ]],
    ],
];
