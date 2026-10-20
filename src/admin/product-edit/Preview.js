import { __, sprintf } from '@wordpress/i18n';
import { buttonValue, storedValue } from './rows';

/**
 * A column's values per tier, or one value when every tier has the same.
 * Mirrors mbc_product_table_tier_values() in the block's render.php.
 *
 * @param {Object[]} rows   Rows.
 * @param {Object}   column Column.
 * @return {string[]} Values.
 */
function tierValues(rows, column) {
  const values = rows.map((row) => storedValue(row, column).trim());
  return new Set(values).size === 1 ? [values[0]] : values;
}

/**
 * The first usable link for a button column across the rows.
 *
 * @param {Object[]} rows   Rows.
 * @param {Object}   column Button column.
 * @return {string|null} Button text, or null without a link.
 */
function buttonText(rows, column) {
  for (const row of rows) {
    const button = buttonValue(row, column);
    if (button.url.trim()) {
      return button.text.trim() || column.label;
    }
  }
  return null;
}

/**
 * Footnote marker after a heading.
 *
 * @param {Object} props        Props.
 * @param {Object} props.column Column.
 * @return {Element|null} Marker.
 */
function Marker({ column }) {
  return column.footnote_marker ? (
    <sup className="mbc-pt__fn-ref">{column.footnote_marker}</sup>
  ) : null;
}

/**
 * Live preview of this product's row, using the Product Table block's CSS
 * (standard layout). The block switches to cards in narrow containers, so
 * both are rendered, as on the site.
 *
 * @param {Object} props Props.
 * @return {Element} Preview.
 */
export default function Preview({ type, title, rows, missing }) {
  const columns = type.mbc_table.columns.filter((column) => column.visible);
  const values = columns.filter((column) => column.data_type !== 'button');
  const buttons = columns.filter((column) => column.data_type === 'button');
  const ordered = [...values, ...buttons];
  const name = title.trim() || __('(no name)', 'mbc-product-table');
  const hidden = missing.length > 0;

  const nameCell = (
    <>
      <span className="mbc-pt__name">{name}</span>
      {hidden && (
        <span className="mbc-pt__editor-note">
          {sprintf(
            /* translators: %s: column names. */
            __('Hidden on site: missing %s', 'mbc-product-table'),
            missing.join(', '),
          )}
        </span>
      )}
    </>
  );

  const button = (column, className = '') => {
    const text = buttonText(rows, column);
    return text ? (
      <span className={`mbc-pt__button wp-element-button ${className}`.trim()}>
        {text}
      </span>
    ) : null;
  };

  const phoneValues = values.filter((column) => column.phone);
  const cardValues = (row) => (
    <dl className="mbc-pt__card-values">
      {phoneValues.map((column) => {
        const value = storedValue(row, column).trim();
        return value ? (
          <div key={column.id}>
            <dt>
              {column.label}
              <Marker column={column} />
            </dt>
            <dd>{value}</dd>
          </div>
        ) : null;
      })}
    </dl>
  );

  return (
    <div className="mbc-preview">
      <p className="mbc-muted">
        {__(
          'Updates as you type. Shows the table as it appears on wide screens and as a card on phones.',
          'mbc-product-table',
        )}
      </p>
      <div className="mbc-pt mbc-pt--standard" aria-hidden="true">
        <div className="mbc-pt__table-wrap">
          <table className="mbc-pt__table">
            <thead>
              <tr>
                <th scope="col" className="mbc-pt__col-name">
                  {type.mbc_table.title_label}
                </th>
                {ordered.map((column) => (
                  <th
                    scope="col"
                    key={column.id}
                    className={
                      column.data_type === 'button'
                        ? 'mbc-pt__col-action'
                        : `mbc-pt__cell mbc-pt__cell--${column.format}`
                    }
                  >
                    {column.data_type === 'button' ? null : (
                      <>
                        {column.label}
                        <Marker column={column} />
                      </>
                    )}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              <tr className={hidden ? 'mbc-pt__hidden-row' : undefined}>
                <th scope="row" className="mbc-pt__col-name">
                  {nameCell}
                </th>
                {ordered.map((column) => (
                  <td
                    key={column.id}
                    className={`mbc-pt__cell mbc-pt__cell--${column.format}`}
                  >
                    {column.data_type === 'button'
                      ? button(column)
                      : (() => {
                          const tiers = tierValues(rows, column);
                          return tiers.length === 1
                            ? tiers[0]
                            : tiers.map((value, i) => (
                                <span className="mbc-pt__tier" key={i}>
                                  {value || ' '}
                                </span>
                              ));
                        })()}
                  </td>
                ))}
              </tr>
            </tbody>
          </table>
        </div>

        <ul className="mbc-pt__cards">
          <li className={`mbc-pt__card${hidden ? ' mbc-pt__hidden-row' : ''}`}>
            <h3 className="mbc-pt__card-title">{nameCell}</h3>
            {rows.length > 1 ? (
              <ol className="mbc-pt__card-tiers">
                {rows.map((row, i) => (
                  <li key={i}>{cardValues(row)}</li>
                ))}
              </ol>
            ) : (
              cardValues(rows[0])
            )}
            {buttons
              .filter((column) => column.phone)
              .map((column) => (
                <span key={column.id}>
                  {button(column, 'mbc-pt__card-button')}
                </span>
              ))}
          </li>
        </ul>
      </div>
      <p className="mbc-sr-only">
        {__(
          'The preview is hidden from screen readers. The fields above hold the same values.',
          'mbc-product-table',
        )}
      </p>
    </div>
  );
}
