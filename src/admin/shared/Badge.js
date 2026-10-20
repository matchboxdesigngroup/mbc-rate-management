/**
 * A small status pill.
 *
 * @param {Object} props          Props.
 * @param {string} props.tone     'info' or 'warning'.
 * @param {*}      props.children Text.
 * @return {Element} Badge.
 */
export default function Badge({ tone = 'info', children }) {
  return <span className={`mbc-badge mbc-badge--${tone}`}>{children}</span>;
}
