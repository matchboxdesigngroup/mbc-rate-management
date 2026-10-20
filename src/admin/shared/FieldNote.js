import { Icon, caution, error as errorIcon } from '@wordpress/icons';

const ICONS = { error: errorIcon, warning: caution };

/**
 * A short note under a field: neutral, warning or error.
 *
 * @param {Object} props          Props.
 * @param {string} props.tone     '', 'warning' or 'error'.
 * @param {string} props.id       Optional ID, for aria-describedby.
 * @param {*}      props.children Text.
 * @return {Element} Note.
 */
export default function FieldNote({ tone = '', id, children }) {
  return (
    <div
      id={id}
      className={`mbc-field-note${tone ? ` mbc-field-note--${tone}` : ''}`}
    >
      {ICONS[tone] && <Icon icon={ICONS[tone]} size={16} />}
      <span>{children}</span>
    </div>
  );
}
