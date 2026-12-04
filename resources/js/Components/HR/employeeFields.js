/**
 * Employee record add/edit fields for RecordModal. Adding also picks the
 * person (`userOptions`); editing never changes whose record it is.
 */
export const employeeFields = (employmentStatusOptions, userOptions = null) => [
    ...(userOptions ? [{ key: 'user_id', label: 'Employee', type: 'select', required: true, span: 'full', options: userOptions }] : []),
    { key: 'employee_number', label: 'Employee number' },
    { key: 'biometric_id', label: 'Biometric ID', help: 'The number their fingerprint or face is enrolled under on the biometric device (up to 6 digits). Their DTR is built from the punches under this number.' },
    { key: 'is_pwd', label: 'Person with disability (PWD)', type: 'checkbox' },
    { key: 'pwd_id_number', label: 'PWD ID number', help: 'Only if they are a PWD. Kept encrypted.' },
    { key: 'employment_status', label: 'Employment status', type: 'select', options: [{ value: '', label: 'Not set' }, ...employmentStatusOptions] },
    { key: 'original_appointment_date', label: 'Original appointment date', type: 'date', help: 'When their government service began.' },
    { key: 'csc_entry_date', label: 'Date entered the CSC', type: 'date', help: 'Only if they came from another agency. Loyalty awards count CSC service only; leave empty if they started in the CSC.' },
    { key: 'separation_date', label: 'Separation date', type: 'date' },
    { key: 'separation_reason', label: 'Reason for separation' },
    { key: 'remarks', label: 'Remarks', type: 'textarea' },
];

export const employeeDefaults = {
    employee_number: '',
    biometric_id: '',
    is_pwd: false,
    pwd_id_number: '',
    employment_status: '',
    original_appointment_date: '',
    csc_entry_date: '',
    separation_date: '',
    separation_reason: '',
    remarks: '',
};

export const employeeNullable = ['employee_number', 'biometric_id', 'pwd_id_number', 'employment_status', 'original_appointment_date', 'csc_entry_date', 'separation_date', 'separation_reason', 'remarks'];
