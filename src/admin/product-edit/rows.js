import { toDisplay, toStored } from '../shared/values';

// Row values are kept as saved, except text fields being edited, which hold
// { __display } with the value as typed (without its sign).

/**
 * Read a text value for display.
 *
 * @param {Object} row    Row.
 * @param {Object} column Column.
 * @return {string} Value.
 */
export const displayValue = (row, column) =>
  row[column.id]?.__display ?? toDisplay(row[column.id], column.format);

/**
 * Stored form of a row value.
 *
 * @param {Object} row    Row.
 * @param {Object} column Column.
 * @return {string} Value.
 */
export const storedValue = (row, column) => {
  const value = row[column.id];
  if (value?.__display !== undefined) {
    return toStored(value.__display, column.format);
  }
  return typeof value === 'string' ? value : '';
};

/**
 * Button value of a row.
 *
 * @param {Object} row    Row.
 * @param {Object} column Column.
 * @return {{text: string, url: string, newWindow: boolean}} Button.
 */
export const buttonValue = (row, column) => {
  const value = row[column.id];
  return value && typeof value === 'object' && !('__display' in value)
    ? {
        text: value.text || '',
        url: value.url || '',
        newWindow: !!value.newWindow,
      }
    : { text: '', url: '', newWindow: false };
};

/**
 * Labels of visible value columns the first row is missing. Products
 * missing any are hidden from rate tables on the site.
 *
 * @param {Object[]} columns Columns.
 * @param {Object}   row     First row.
 * @return {string[]} Labels.
 */
export const missingLabels = (columns, row) =>
  columns
    .filter(
      (column) =>
        column.visible &&
        column.data_type !== 'button' &&
        storedValue(row, column).trim() === '',
    )
    .map((column) => column.label);
