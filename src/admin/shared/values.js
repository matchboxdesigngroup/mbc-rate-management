/**
 * Rate values are stored as strings with their sign ("4.15%", "$1,000").
 * Inputs show the number only; the sign is drawn next to the field by CSS.
 */

export const RATE_PATTERN = /^\d{1,2}(\.\d{1,3})?$/;
export const AMOUNT_PATTERN = /^\d{1,3}(,?\d{3})*(\.\d{1,2})?$/;

/**
 * Value to show in an input.
 *
 * @param {*}      value  Stored value.
 * @param {string} format Column format.
 * @return {string} Value without its sign.
 */
export function toDisplay(value, format) {
  const text =
    typeof value === 'string' || typeof value === 'number'
      ? String(value).trim()
      : '';
  if (format === 'percent') {
    return text.replace(/\s*%$/, '');
  }
  if (format === 'currency') {
    return text.replace(/^\$\s*/, '');
  }
  return text;
}

/**
 * Strip a typed sign, since the field already shows it.
 *
 * @param {string} value  Typed value.
 * @param {string} format Column format.
 * @return {string} Value.
 */
export function cleanInput(value, format) {
  if (format === 'percent') {
    return value.replace(/%/g, '').trimStart();
  }
  if (format === 'currency') {
    return value.replace(/\$/g, '').trimStart();
  }
  return value;
}

/**
 * Value to store, with its sign. Text that isn't a number is kept as typed.
 *
 * @param {string} value  Displayed value.
 * @param {string} format Column format.
 * @return {string} Stored value.
 */
export function toStored(value, format) {
  const text = value.trim();
  if (text === '') {
    return '';
  }
  if (format === 'percent' && /^\d+(\.\d+)?$/.test(text)) {
    return `${padDecimals(text)}%`;
  }
  if (format === 'currency' && /^\d/.test(text)) {
    return `$${text}`;
  }
  return text;
}

/**
 * Validation message for a displayed value, or '' if it's fine.
 *
 * @param {string} value  Displayed value.
 * @param {string} format Column format.
 * @return {string} Message.
 */
export function validate(value, format) {
  const text = value.trim();
  if (text === '') {
    return '';
  }
  if (format === 'percent' && !RATE_PATTERN.test(text)) {
    return 'Use a number, e.g. 4.15';
  }
  if (format === 'currency' && !AMOUNT_PATTERN.test(text)) {
    return 'Use an amount, e.g. 1,000';
  }
  return '';
}

/**
 * Whether a column is the APY / the interest rate, for the "APY is lower" check.
 *
 * @param {Object} column Column with a title.
 * @return {boolean} Whether it's the APY.
 */
export const isApy = (column) => /\bAPY\b/i.test(column.title);
export const isInterestRate = (column) =>
  /\binterest rate\b/i.test(column.title);

/**
 * Find the APY and interest rate columns, if a list has both.
 *
 * @param {Object[]} columns Columns.
 * @return {{apy: Object, rate: Object}|null} The pair.
 */
export function findApyPair(columns) {
  const apy = columns.find(isApy);
  const rate = columns.find(isInterestRate);
  return apy && rate ? { apy, rate } : null;
}

/**
 * Whether the APY is lower than the interest rate (both valid numbers).
 *
 * @param {string} apy  Displayed APY.
 * @param {string} rate Displayed interest rate.
 * @return {boolean} Whether to warn.
 */
export function apyBelowRate(apy, rate) {
  return (
    RATE_PATTERN.test(apy.trim()) &&
    RATE_PATTERN.test(rate.trim()) &&
    parseFloat(apy) < parseFloat(rate)
  );
}

/**
 * Give a rate at least two decimal places, so rates read alike ("3" → "3.00").
 * Matches mbc_pad_decimals() in includes/rates-admin.php.
 *
 * @param {string} number Number without its sign.
 * @return {string} Number.
 */
export function padDecimals(number) {
  const [whole, decimals = ''] = number.split('.');
  return `${whole}.${decimals.padEnd(2, '0')}`;
}

/**
 * Warning for a rate that looks like a typo, e.g. 41.5 for 4.15, or ''.
 * Doesn't block publishing.
 *
 * @param {string} value    Displayed value.
 * @param {string} original Displayed value before editing.
 * @param {string} format   Column format.
 * @return {string} Message.
 */
export function plausibility(value, original, format) {
  if (format !== 'percent' || !RATE_PATTERN.test(value.trim())) {
    return '';
  }
  const next = parseFloat(value);
  if (next > 15) {
    return 'Over 15%. Check the decimal point.';
  }
  if (RATE_PATTERN.test(original.trim())) {
    const before = parseFloat(original);
    if (Math.abs(next - before) > 1) {
      return `Big change from ${original}%. Check before publishing.`;
    }
  }
  return '';
}
