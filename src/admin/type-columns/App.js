import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import {
  Button,
  SelectControl,
  TextControl,
  ToggleControl,
} from '@wordpress/components';
import { chevronDown, chevronUp, closeSmall } from '@wordpress/icons';
import Badge from '../shared/Badge';

const FORMAT_NAMES = {
  percent: __('Percent', 'mbc-product-table'),
  currency: __('Currency', 'mbc-product-table'),
  text: __('Text', 'mbc-product-table'),
  button: __('Button', 'mbc-product-table'),
};

const ADD_SELECT_ID = 'mbc-type-columns-add';

export default function App({ boot }) {
  const attributes = new Map(boot.attributes.map((attr) => [attr.id, attr]));
  const [columns, setColumns] = useState(() =>
    boot.columns.filter((column) => attributes.has(column.id)),
  );
  const [titleLabel, setTitleLabel] = useState(boot.titleLabel);
  const [addId, setAddId] = useState('');
  const [focus, setFocus] = useState(null);
  const buttons = useRef({});

  // On the add screen the form is sent over AJAX and stays on the page:
  // start the next type empty.
  useEffect(() => {
    const $ = window.jQuery;
    if (boot.termId || !$) {
      return undefined;
    }
    const onAdded = (event, xhr, settings) => {
      if (
        typeof settings?.data === 'string' &&
        settings.data.includes('action=add-tag')
      ) {
        setColumns([]);
        setTitleLabel('');
      }
    };
    $(document).on('ajaxSuccess', onAdded);
    return () => $(document).off('ajaxSuccess', onAdded);
  }, [boot.termId]);

  // Keep keyboard focus on the control that moved or the next sensible one.
  useEffect(() => {
    if (!focus) {
      return;
    }
    const target = focus.keys
      .map((key) => buttons.current[key])
      // Buttons at the ends stay focusable (accessibleWhenDisabled), so
      // focus stays put and pressing again does nothing.
      .find((button) => button && !button.disabled);
    (target || document.getElementById(ADD_SELECT_ID))?.focus();
    setFocus(null);
  }, [focus]);

  const update = (index, patch) =>
    setColumns((current) =>
      current.map((column, i) =>
        i === index ? { ...column, ...patch } : column,
      ),
    );

  const move = (index, step) => {
    const id = columns[index].id;
    setColumns((current) => {
      const next = [...current];
      [next[index], next[index + step]] = [next[index + step], next[index]];
      return next;
    });
    setFocus({ keys: [`${id}-${step < 0 ? 'up' : 'down'}`] });
  };

  const remove = (index) => {
    const next = columns[index + 1] || columns[index - 1];
    setColumns((current) => current.filter((column, i) => i !== index));
    setFocus({ keys: next ? [`${next.id}-remove`] : [] });
  };

  const unused = boot.attributes.filter(
    (attr) => !columns.some((column) => column.id === attr.id),
  );

  const add = () => {
    const id = Number(addId || unused[0]?.id);
    if (!id || columns.some((column) => column.id === id)) {
      return;
    }
    setColumns((current) => [
      ...current,
      { id, label: '', visible: true, phone: true },
    ]);
    setAddId('');
    setFocus({ keys: [`${id}-remove`] });
  };

  const titleText = titleLabel.trim() || boot.defaultTitleText;
  const shown = columns
    .map((column) => ({ ...column, attr: attributes.get(column.id) }))
    .filter((column) => column.visible);
  const ordered = [
    ...shown.filter((column) => column.attr.format !== 'button'),
    ...shown.filter((column) => column.attr.format === 'button'),
  ];
  const headingOf = (column) => column.label.trim() || column.attr.title;
  const phoneList = shown
    .filter((column) => column.phone)
    .map((column) =>
      column.attr.format === 'button'
        ? __('the button', 'mbc-product-table')
        : headingOf(column),
    );

  return (
    <div className="mbc-type-columns">
      <input type="hidden" name="mbc_columns_loaded" value="1" />
      {columns.map((column, i) => (
        <span key={column.id} hidden>
          <input
            type="hidden"
            name={`mbc_columns[${i}][id]`}
            value={column.id}
          />
          <input
            type="hidden"
            name={`mbc_columns[${i}][label]`}
            value={column.label}
          />
          <input
            type="hidden"
            name={`mbc_columns[${i}][visible]`}
            value={column.visible ? '1' : '0'}
          />
          <input
            type="hidden"
            name={`mbc_columns[${i}][phone]`}
            value={column.phone ? '1' : '0'}
          />
        </span>
      ))}

      <p className="mbc-type-columns__intro">
        {__(
          'These columns drive the product edit form, the Rates page and every Product Table block set to this type. Order here is the order on the site.',
          'mbc-product-table',
        )}
      </p>

      <div
        className="mbc-type-columns__scroll"
        role="region"
        tabIndex={0}
        aria-label={__('Table columns', 'mbc-product-table')}
      >
        <table className="widefat mbc-type-columns__table">
          <thead>
            <tr>
              <th scope="col" className="mbc-type-columns__order">
                {__('Order', 'mbc-product-table')}
              </th>
              <th scope="col">{__('Attribute', 'mbc-product-table')}</th>
              <th scope="col">
                {__('Column heading on site', 'mbc-product-table')}
              </th>
              <th scope="col" className="mbc-type-columns__format">
                {__('Format', 'mbc-product-table')}
              </th>
              <th scope="col" className="mbc-type-columns__toggle">
                {__('Visible', 'mbc-product-table')}
              </th>
              <th scope="col" className="mbc-type-columns__toggle">
                {__('Show on phone', 'mbc-product-table')}
              </th>
              <th scope="col" className="mbc-type-columns__remove">
                <span className="mbc-sr-only">
                  {__('Remove', 'mbc-product-table')}
                </span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr className="mbc-type-columns__fixed">
              <td>{__('Fixed', 'mbc-product-table')}</td>
              <th scope="row">{__('Product name', 'mbc-product-table')}</th>
              <td>
                <TextControl
                  __next40pxDefaultSize
                  __nextHasNoMarginBottom
                  name="mbc_title_label"
                  label={__('Product name column heading', 'mbc-product-table')}
                  hideLabelFromVision
                  value={titleLabel}
                  placeholder={boot.defaultTitleText}
                  onChange={setTitleLabel}
                />
              </td>
              <td>{FORMAT_NAMES.text}</td>
              <td>{__('Always', 'mbc-product-table')}</td>
              <td>{__('Always', 'mbc-product-table')}</td>
              <td />
            </tr>
            {columns.map((column, i) => {
              const attr = attributes.get(column.id);
              const isButton = attr.format === 'button';
              return (
                <tr key={column.id}>
                  <td>
                    <div className="mbc-type-columns__move">
                      <Button
                        size="small"
                        icon={chevronUp}
                        label={sprintf(
                          /* translators: %s: attribute name. */
                          __('Move %s up', 'mbc-product-table'),
                          attr.title,
                        )}
                        onClick={() => move(i, -1)}
                        disabled={i === 0}
                        accessibleWhenDisabled
                        ref={(el) => (buttons.current[`${column.id}-up`] = el)}
                      />
                      <Button
                        size="small"
                        icon={chevronDown}
                        label={sprintf(
                          /* translators: %s: attribute name. */
                          __('Move %s down', 'mbc-product-table'),
                          attr.title,
                        )}
                        onClick={() => move(i, 1)}
                        disabled={i === columns.length - 1}
                        accessibleWhenDisabled
                        ref={(el) =>
                          (buttons.current[`${column.id}-down`] = el)
                        }
                      />
                    </div>
                  </td>
                  <th scope="row">
                    <span className="mbc-type-columns__name">{attr.title}</span>
                    {attr.managed && (
                      <Badge>{__('Managed rate', 'mbc-product-table')}</Badge>
                    )}
                  </th>
                  <td>
                    <TextControl
                      __next40pxDefaultSize
                      __nextHasNoMarginBottom
                      label={sprintf(
                        /* translators: %s: attribute name. */
                        __('Heading for %s', 'mbc-product-table'),
                        attr.title,
                      )}
                      hideLabelFromVision
                      value={column.label}
                      placeholder={attr.title}
                      onChange={(label) => update(i, { label })}
                      help={
                        isButton
                          ? __(
                              'Not shown; used as the button text when a product has none.',
                              'mbc-product-table',
                            )
                          : undefined
                      }
                    />
                  </td>
                  <td>{FORMAT_NAMES[attr.format] || attr.format}</td>
                  <td>
                    <ToggleControl
                      __nextHasNoMarginBottom
                      label={
                        <span className="mbc-sr-only">
                          {sprintf(
                            /* translators: %s: attribute name. */
                            __('Show %s in the table', 'mbc-product-table'),
                            attr.title,
                          )}
                        </span>
                      }
                      checked={column.visible}
                      onChange={(visible) => update(i, { visible })}
                    />
                  </td>
                  <td>
                    <ToggleControl
                      __nextHasNoMarginBottom
                      label={
                        <span className="mbc-sr-only">
                          {sprintf(
                            /* translators: %s: attribute name. */
                            __('Show %s on phone', 'mbc-product-table'),
                            attr.title,
                          )}
                        </span>
                      }
                      checked={column.phone}
                      disabled={!column.visible}
                      onChange={(phone) => update(i, { phone })}
                    />
                  </td>
                  <td>
                    <Button
                      size="small"
                      icon={closeSmall}
                      isDestructive
                      label={sprintf(
                        /* translators: %s: attribute name. */
                        __('Remove %s', 'mbc-product-table'),
                        attr.title,
                      )}
                      onClick={() => remove(i)}
                      ref={(el) =>
                        (buttons.current[`${column.id}-remove`] = el)
                      }
                    />
                  </td>
                </tr>
              );
            })}
            {!columns.length && (
              <tr>
                <td colSpan={7} className="mbc-type-columns__empty">
                  {__(
                    'No columns yet. Add an attribute below.',
                    'mbc-product-table',
                  )}
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      <div className="mbc-type-columns__add">
        {unused.length ? (
          <>
            <SelectControl
              __next40pxDefaultSize
              __nextHasNoMarginBottom
              id={ADD_SELECT_ID}
              label={__('Add column', 'mbc-product-table')}
              value={addId || String(unused[0].id)}
              options={unused.map((attr) => ({
                value: String(attr.id),
                label: attr.managed
                  ? sprintf(
                      /* translators: %s: attribute name. */
                      __('%s (managed rate)', 'mbc-product-table'),
                      attr.title,
                    )
                  : attr.title,
              }))}
              onChange={setAddId}
            />
            <Button __next40pxDefaultSize variant="secondary" onClick={add}>
              {__('Add', 'mbc-product-table')}
            </Button>
          </>
        ) : (
          <p className="mbc-muted" id={ADD_SELECT_ID} tabIndex={-1}>
            {__('Every attribute is already a column.', 'mbc-product-table')}
          </p>
        )}
        {boot.newAttributeUrl && (
          <a href={boot.newAttributeUrl} className="mbc-type-columns__new">
            {__('New attribute', 'mbc-product-table')}
          </a>
        )}
      </div>

      <div className="mbc-type-columns__preview">
        <h3>{__('Header preview', 'mbc-product-table')}</h3>
        <div className="mbc-preview">
          <div className="mbc-pt mbc-pt--standard" aria-hidden="true">
            <div className="mbc-pt__table-wrap">
              <table className="mbc-pt__table">
                <thead>
                  <tr>
                    <th scope="col" className="mbc-pt__col-name">
                      {titleText}
                    </th>
                    {ordered.map((column) => (
                      <th
                        scope="col"
                        key={column.id}
                        className={
                          column.attr.format === 'button'
                            ? 'mbc-pt__col-action'
                            : `mbc-pt__cell mbc-pt__cell--${column.attr.format}`
                        }
                      >
                        {column.attr.format === 'button' ? null : (
                          <>
                            {headingOf(column)}
                            {column.attr.footnote_marker && (
                              <sup className="mbc-pt__fn-ref">
                                {column.attr.footnote_marker}
                              </sup>
                            )}
                          </>
                        )}
                      </th>
                    ))}
                  </tr>
                </thead>
              </table>
            </div>
          </div>
        </div>
        <p className="mbc-muted">
          {[
            sprintf(
              /* translators: %s: column headings. */
              __('Table headings: %s.', 'mbc-product-table'),
              [
                titleText,
                ...ordered
                  .filter((c) => c.attr.format !== 'button')
                  .map(headingOf),
              ].join(', '),
            ),
            phoneList.length
              ? sprintf(
                  /* translators: %s: list of columns. */
                  __(
                    'On a phone, each product becomes a card showing %s.',
                    'mbc-product-table',
                  ),
                  phoneList.join(', '),
                )
              : __(
                  'On a phone, each product becomes a card showing only its name.',
                  'mbc-product-table',
                ),
          ].join(' ')}
        </p>
      </div>
    </div>
  );
}
