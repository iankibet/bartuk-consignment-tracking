export const containerStatusFields = (options) => [
    { name: 'status', type: 'select', label: 'New status', required: true, options },
    { name: 'occurred_at', type: 'date', withTime: true, label: 'When did it happen? (EAT)', helper: 'Sets the date for this status. Leave blank to use the current time.' },
    { name: 'remarks', type: 'textarea', rows: 2, label: 'Remarks', placeholder: 'Optional. Shown in the history.' },
];
