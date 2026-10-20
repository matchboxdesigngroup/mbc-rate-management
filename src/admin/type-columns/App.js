import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import {
  Button,
  SelectControl,
  TextControl,
  ToggleControl,
} from '@wordpress/components';
import { speak } from '@wordpress/a11y';
import { chevronDown, chevronUp } from '@wordpress/icons';
import Badge from '../shared/Badge';

const FORMAT_NAMES = {
  percent: __('Percent', 'mbc-product-table'),
  currency: __('Currency', 'mbc-product-table'),
  text: __('Text', 'mbc-product-table'),
  button: __('Button', 'mbc-product-table'),
};

const ADD_SELECT_ID = 'mbc-type-columns-add';

// Below this width the builder switches from a table to a stacked list.
const COMPACT_WIDTH = 640;

export default function App({ boot }) {
  const attributes = new Map(boot.attributes.map((attr) => [attr.id, attr]));
  const [columns, setColumns] = useState(() =>
    boot.columns.filter((column) => attributes.has(column.id)),
  );
  const [titleLabel, setTitleLabel] = useState(boot.titleLabel);
  const [addId, setAddId] = useState('');
  const [focus, setFocus] = useState(null);
  const buttons = useRef({});
  const rootRef = useRef();
  const [compact, setCompact] = useState(false);

  // Narrow spaces (the add form's column, phones) get a stacked list
  // instead of the wide table.
  useEffect(() => {
    const root = rootRef.current;
    if (!root || !window.ResizeObserver) {
      return undefined;
    }
    const observer = new window.ResizeObserver(([entry]) =>
      setCompact(entry.contentRect.width < COMPACT_WIDTH),
    );
    observer.observe(root);
    return () => observer.disconnect();
  }, []);
  const saved = useRef(null);
  const submitting = useRef(false);

  // What was loaded, to tell whether there are unsaved changes.
  const snapshot = JSON.stringify({ columns, titleLabel });
  if (saved.current === null) {
    saved.current = snapshot;
  }
  const dirty = snapshot !== saved.current;

  // Warn before leaving the edit screen with unsaved column changes.
  useEffect(() => {
    const form = document.getElementById('edittag');
    const onSubmit = () => {
      submitting.current = true;
    };
    form?.addEventListener('submit', onSubmit);
    return () => form?.removeEventListener('submit', onSubmit);
  }, []);

  useEffect(() => {
    if (!dirty || !boot.termId) {
      return undefined;
    }
    const warn = (event) => {
      if (submitting.current) {
        return;
      }
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty, boot.termId]);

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
        saved.current = JSON.stringify({ columns: [], titleLabel: '' });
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

  const titleOf = (id) => attributes.get(id)?.title || '';

  const move = (index, step) => {
    const id = columns[index].id;
    speak(
      sprintf(
        /* translators: 1: attribute name, 2: new position, 3: number of columns. */
        __('%1$s moved to position %2$d of %3$d.', 'mbc-product-table'),
        titleOf(id),
        index + step + 1,
        columns.length,
      ),
    );
    setColumns((current) => {
      const next = [...current];
      [next[index], next[index + step]] = [next[index + step], next[index]];
      return next;
    });
    setFocus({ keys: [`${id}-${step < 0 ? 'up' : 'down'}`] });
  };

  const remove = (index) => {
    const next = columns[index + 1] || columns[index - 1];
    speak(
      sprintf(
        /* translators: %s: attribute name. */
        __('%s removed. Save to apply.', 'mbc-product-table'),
        titleOf(columns[index].id),
      ),
    );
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
    speak(
      sprintf(
        /* translators: %s: attribute name. */
        __('%s added as the last column.', 'mbc-product-table'),
        titleOf(id),
      ),
    );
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
  const phoneList = ordered
    .filter((column) => column.phone)
    .map((column) =>
      column.attr.format === 'button'
        ? __('the button', 'mbc-product-table')
        : headingOf(column),
    );

  // Controls shared by the wide table and the compact list.
  const moveButtons = (column, i, attr) => (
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
        ref={(el) => (buttons.current[`${column.id}-down`] = el)}
      />
    </div>
  );

  const removeButton = (column, i, attr) => (
    <Button
      variant="link"
      isDestructive
      className="mbc-type-columns__remove"
      aria-label={sprintf(
        /* translators: %s: attribute name. */
        __('Remove %s', 'mbc-product-table'),
        attr.title,
      )}
      onClick={() => remove(i)}
      ref={(el) => (buttons.current[`${column.id}-remove`] = el)}
    >
      {__('Remove', 'mbc-product-table')}
    </Button>
  );

  const headingField = (column, i, attr, visibleLabel) => (
    <TextControl
      __next40pxDefaultSize
      __nextHasNoMarginBottom
      label={
        visibleLabel ? (
          <>
            {__('Column heading on site', 'mbc-product-table')}
            <span className="mbc-sr-only">
              {sprintf(
                /* translators: %s: attribute name. */
                __(' for %s', 'mbc-product-table'),
                attr.title,
              )}
            </span>
          </>
        ) : (
          sprintf(
            /* translators: %s: attribute name. */
            __('Heading for %s', 'mbc-product-table'),
            attr.title,
          )
        )
      }
      hideLabelFromVision={!visibleLabel}
      value={column.label}
      onChange={(label) => update(i, { label })}
      help={
        attr.format === 'button'
          ? __(
              'Not shown on the site. Used as the button text when a product has none.',
              'mbc-product-table',
            )
          : sprintf(
              /* translators: %s: attribute name. */
              __('Leave blank to use “%s”.', 'mbc-product-table'),
              attr.title,
            )
      }
    />
  );

  const toggle = (kind, column, i, attr, visibleLabel) => {
    const isPhone = kind === 'phone';
    const full = sprintf(
      isPhone
        ? /* translators: %s: attribute name. */
          __('Show %s on phone', 'mbc-product-table')
        : /* translators: %s: attribute name. */
          __('Show %s in the table', 'mbc-product-table'),
      attr.title,
    );
    return (
      <ToggleControl
        __nextHasNoMarginBottom
        label={
          visibleLabel ? (
            <>
              {isPhone
                ? __('Show on phone', 'mbc-product-table')
                : __('Visible', 'mbc-product-table')}
              <span className="mbc-sr-only"> ({attr.title})</span>
            </>
          ) : (
            <span className="mbc-sr-only">{full}</span>
          )
        }
        checked={isPhone ? column.phone : column.visible}
        disabled={isPhone && !column.visible}
        onChange={(value) => update(i, { [kind]: value })}
      />
    );
  };

  const titleField = (visibleLabel) => (
    <TextControl
      __next40pxDefaultSize
      __nextHasNoMarginBottom
      name="mbc_title_label"
      label={__('Product name column heading', 'mbc-product-table')}
      hideLabelFromVision={!visibleLabel}
      value={titleLabel}
      onChange={setTitleLabel}
      help={sprintf(
        /* translators: %s: default heading. */
        __('Leave blank to use “%s”.', 'mbc-product-table'),
        boot.defaultTitleText,
      )}
    />
  );

  const empty = (
    <>{__('No columns yet. Add an attribute below.', 'mbc-product-table')}</>
  );

  return (
    <div className="mbc-type-columns" ref={rootRef}>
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

      {boot.termId > 0 && (
        <a href={boot.typesUrl} className="mbc-type-columns__back">
          {__('← Product types', 'mbc-product-table')}
        </a>
      )}
      <h2 className={boot.termId ? 'mbc-sr-only' : 'mbc-type-columns__title'}>
        {__('Table columns', 'mbc-product-table')}
      </h2>
      <p className="mbc-type-columns__intro">
        {__(
          'These columns drive the product edit form, the Rates page and every Product Table block set to this type. They show on the site in this order, except buttons, which always come last.',
          'mbc-product-table',
        )}{' '}
        {__(
          'A column that isn’t visible stays editable on products but doesn’t show in tables, and products aren’t hidden for leaving it empty.',
          'mbc-product-table',
        )}
      </p>

      {compact ? (
        <>
          <div className="mbc-type-columns__title-field">
            {titleField(true)}
          </div>
          {columns.length ? (
            <ul className="mbc-type-columns__list">
              {columns.map((column, i) => {
                const attr = attributes.get(column.id);
                return (
                  <li key={column.id} className="mbc-type-columns__item">
                    <div className="mbc-type-columns__item-head">
                      <div>
                        <strong className="mbc-type-columns__name">
                          {attr.title}
                        </strong>
                        {attr.managed && (
                          <Badge>
                            {__('Managed rate', 'mbc-product-table')}
                          </Badge>
                        )}
                        <span className="mbc-type-columns__format-note">
                          {FORMAT_NAMES[attr.format] || attr.format}
                        </span>
                      </div>
                      {moveButtons(column, i, attr)}
                    </div>
                    {headingField(column, i, attr, true)}
                    <div className="mbc-type-columns__item-foot">
                      <div className="mbc-type-columns__toggles">
                        {toggle('visible', column, i, attr, true)}
                        {toggle('phone', column, i, attr, true)}
                      </div>
                      {removeButton(column, i, attr)}
                    </div>
                  </li>
                );
              })}
            </ul>
          ) : (
            <p className="mbc-type-columns__empty mbc-type-columns__empty--list">
              {empty}
            </p>
          )}
        </>
      ) : (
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
              </tr>
            </thead>
            <tbody>
              <tr className="mbc-type-columns__fixed">
                <td>{__('Fixed', 'mbc-product-table')}</td>
                <th scope="row">{__('Product name', 'mbc-product-table')}</th>
                <td>{titleField(false)}</td>
                <td>{FORMAT_NAMES.text}</td>
                <td>{__('Always', 'mbc-product-table')}</td>
                <td>{__('Always', 'mbc-product-table')}</td>
              </tr>
              {columns.map((column, i) => {
                const attr = attributes.get(column.id);
                return (
                  <tr key={column.id}>
                    <td>{moveButtons(column, i, attr)}</td>
                    <th scope="row">
                      <span className="mbc-type-columns__name">
                        {attr.title}
                      </span>
                      {attr.managed && (
                        <Badge>{__('Managed rate', 'mbc-product-table')}</Badge>
                      )}
                      {removeButton(column, i, attr)}
                    </th>
                    <td>{headingField(column, i, attr, false)}</td>
                    <td>{FORMAT_NAMES[attr.format] || attr.format}</td>
                    <td>{toggle('visible', column, i, attr, false)}</td>
                    <td>{toggle('phone', column, i, attr, false)}</td>
                  </tr>
                );
              })}
              {!columns.length && (
                <tr>
                  <td colSpan={6} className="mbc-type-columns__empty">
                    {empty}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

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
          <a
            href={boot.newAttributeUrl}
            className="mbc-type-columns__new"
            target="_blank"
            rel="noreferrer"
          >
            {__('New attribute', 'mbc-product-table')}
            <span className="mbc-sr-only">
              {' '}
              {__('(opens in a new tab)', 'mbc-product-table')}
            </span>
          </a>
        )}
      </div>

      <div className="mbc-type-columns__preview">
        <h3>{__('Header preview', 'mbc-product-table')}</h3>
        {!compact && (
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
        )}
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
