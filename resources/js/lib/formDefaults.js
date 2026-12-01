// ShForm gives a field's own `value` priority over `currentData`, so a field
// with a default (e.g. { name: 'currency', value: 'KES' }) would show the
// default instead of the record's value in edit forms. withData() drops the
// default for every field the data has a value for:
//
//   <ShDialogForm :fields="withData(fields, editing)" :current-data="editing" />
export const withData = (fields, data) => {
    if (!data) return fields;
    return fields.map((field) => {
        if (typeof field !== 'object' || !('value' in field)) return field;
        const v = data[field.name];
        if (v === undefined || v === null) return field;
        const { value, ...rest } = field;
        return rest;
    });
};
