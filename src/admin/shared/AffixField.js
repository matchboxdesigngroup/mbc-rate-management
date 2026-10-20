import { TextControl } from '@wordpress/components';

/**
 * A TextControl with its "%" or "$" drawn next to it by CSS (see shared.scss).
 *
 * @param {Object} props           Props.
 * @param {string} props.format    Column format.
 * @param {string} props.className Extra class.
 * @return {Element} Field.
 */
export default function AffixField({ format, className = '', ...props }) {
  const numeric = format === 'percent' || format === 'currency';
  return (
    <div className={`mbc-affix mbc-affix--${format} ${className}`.trim()}>
      <TextControl
        __next40pxDefaultSize
        __nextHasNoMarginBottom
        inputMode={numeric ? 'decimal' : undefined}
        autoComplete="off"
        {...props}
      />
    </div>
  );
}
