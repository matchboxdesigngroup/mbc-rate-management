import { __, sprintf } from '@wordpress/i18n';
import { createPortal, useEffect, useRef, useState } from '@wordpress/element';
import {
  Button,
  CheckboxControl,
  Notice,
  Spinner,
  TextControl,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { Icon, check } from '@wordpress/icons';
import AffixField from '../shared/AffixField';
import Badge from '../shared/Badge';
import FieldNote from '../shared/FieldNote';
import { cleanInput, plausibility, validate } from '../shared/values';
import Preview from './Preview';
import { buttonValue, displayValue, missingLabels, storedValue } from './rows';

// The ACF "Product Type" radio in the sidebar.
const TYPE_RADIO =
  '.acf-field[data-name="choose_product_type"] input[type="radio"]';

/**
 * Turn saved rows into editable state: text values without their sign,
 * buttons as { text, url, newWindow }.
 *
 * @param {Object[]} rows Saved rows.
 * @return {Object[]} Rows keyed by attribute ID, values as displayed.
 */
function initialRows(rows) {
  return (rows.length ? rows : [{}]).map((row) => ({ ...row }));
}

export default function App({ boot }) {
  const [typeId, setTypeId] = useState(() => {
    const checked = document.querySelector(`${TYPE_RADIO}:checked`);
    return checked ? Number(checked.value) : boot.typeId;
  });
  const [types, setTypes] = useState(boot.types || {});
  const [loadError, setLoadError] = useState('');
  const [rows, setRows] = useState(() => initialRows(boot.rows));
  const [title, setTitle] = useState(
    () => document.getElementById('title')?.value || '',
  );
  const [focusTier, setFocusTier] = useState(null);
  const [blocked, setBlocked] = useState(false);
  const addTierRef = useRef();
  const tiersRef = useRef();
  const rootRef = useRef();
  const initial = useRef(JSON.stringify(initialRows(boot.rows)));
  const submitting = useRef(false);

  // Follow the sidebar Product Type radio.
  useEffect(() => {
    const onChange = (event) => {
      if (event.target.matches?.(TYPE_RADIO)) {
        setTypeId(Number(event.target.value));
      }
    };
    document.addEventListener('change', onChange);
    return () => document.removeEventListener('change', onChange);
  }, []);

  // Follow the product name, for the preview.
  useEffect(() => {
    const input = document.getElementById('title');
    if (!input) {
      return undefined;
    }
    const onInput = () => setTitle(input.value);
    input.addEventListener('input', onInput);
    return () => input.removeEventListener('input', onInput);
  }, []);

  // Load the type's columns as soon as it's picked.
  useEffect(() => {
    if (!typeId || types[typeId]) {
      return;
    }
    let cancelled = false;
    setLoadError('');
    apiFetch({
      path: `/wp/v2/product-type/${typeId}?_fields=id,name,mbc_table`,
    })
      .then((type) => {
        if (!cancelled) {
          setTypes((current) => ({ ...current, [typeId]: type }));
        }
      })
      .catch((error) => {
        if (!cancelled) {
          setLoadError(
            error?.message ||
              __(
                'The fields for this product type could not be loaded.',
                'mbc-product-table',
              ),
          );
        }
      });
    return () => {
      cancelled = true;
    };
  }, [typeId, types]);

  // Warn before leaving with unsaved rate details. WP's own check only
  // covers the title and content.
  const dirty = JSON.stringify(rows) !== initial.current;
  useEffect(() => {
    if (!dirty) {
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
  }, [dirty]);

  // Move focus into a tier that was just added.
  useEffect(() => {
    if (focusTier === null) {
      return;
    }
    tiersRef.current
      ?.querySelector(`[data-tier="${focusTier}"] input`)
      ?.focus();
    setFocusTier(null);
  }, [focusTier]);

  const type = typeId ? types[typeId] : null;
  const columns = type?.mbc_table?.columns || [];
  const valueColumns = columns.filter(
    (column) => column.data_type !== 'button',
  );
  const buttonColumns = columns.filter(
    (column) => column.data_type === 'button',
  );
  const hasManaged = columns.some((column) => column.managed);

  // Managed rates that can't be saved as entered. The save keeps their old
  // value, so stop the form instead of losing the edit quietly.
  const invalid = [];
  rows.forEach((row, rowIndex) =>
    valueColumns.forEach((column) => {
      if (
        column.managed &&
        validate(displayValue(row, column), column.format)
      ) {
        invalid.push({ rowIndex, column });
      }
    }),
  );
  const invalidRef = useRef(invalid);
  invalidRef.current = invalid;

  useEffect(() => {
    const form = document.getElementById('post');
    if (!form) {
      return undefined;
    }
    // Capture phase, so this runs before WP disables the buttons.
    const onSubmit = (event) => {
      if (invalidRef.current.length) {
        event.preventDefault();
        event.stopImmediatePropagation();
        setBlocked(true);
        rootRef.current?.querySelector('[aria-invalid="true"]')?.focus();
        return;
      }
      submitting.current = true;
    };
    form.addEventListener('submit', onSubmit, true);
    return () => form.removeEventListener('submit', onSubmit, true);
  }, []);

  useEffect(() => {
    if (!invalid.length) {
      setBlocked(false);
    }
  }, [invalid.length]);

  const setText = (rowIndex, column, value) =>
    setRows((current) =>
      current.map((row, i) =>
        i === rowIndex
          ? {
              ...row,
              [column.id]: { __display: cleanInput(value, column.format) },
            }
          : row,
      ),
    );

  const setButton = (rowIndex, column, patch) =>
    setRows((current) =>
      current.map((row, i) =>
        i === rowIndex
          ? { ...row, [column.id]: { ...buttonValue(row, column), ...patch } }
          : row,
      ),
    );

  const addTier = () => {
    setRows((current) => [...current, {}]);
    setFocusTier(rows.length);
  };

  const removeTier = (rowIndex) => {
    setRows((current) => current.filter((row, i) => i !== rowIndex));
    addTierRef.current?.focus();
  };

  // The value a field had when the page loaded, for "big change" warnings.
  const originalValue = (rowIndex, column) =>
    boot.rows[rowIndex] ? displayValue(boot.rows[rowIndex], column) : '';

  // Visible value columns left empty in a tier.
  const tierEmpty = (row) =>
    valueColumns
      .filter(
        (column) => column.visible && storedValue(row, column).trim() === '',
      )
      .map((column) => column.title);

  const slot = (id) =>
    document.querySelector(`.mbc-app-slot[data-slot="${id}"]`);
  const previewSlot = slot('mbc_rate_preview');
  const shownOnSlot = slot('mbc_shown_on');

  const pages = (typeId && boot.pages[typeId]) || [];
  const missing = type ? missingLabels(columns, rows[0]) : [];

  let body;
  if (!typeId) {
    body = (
      <p>
        {__(
          'Choose a product type in the sidebar to see its fields.',
          'mbc-product-table',
        )}
      </p>
    );
  } else if (loadError) {
    body = (
      <Notice status="error" isDismissible={false}>
        {loadError}
      </Notice>
    );
  } else if (!type) {
    body = (
      <p className="mbc-rate-details__loading">
        <Spinner /> {__('Loading fields…', 'mbc-product-table')}
      </p>
    );
  } else if (!columns.length) {
    body = (
      <p>
        {__('This product type has no attributes yet.', 'mbc-product-table')}
      </p>
    );
  } else {
    body = (
      <>
        {blocked && invalid.length > 0 && (
          <Notice status="error" isDismissible={false}>
            {sprintf(
              /* translators: %s: field names. */
              __('Not saved. Fix these rates first: %s.', 'mbc-product-table'),
              invalid
                .map(
                  ({ rowIndex, column }) =>
                    column.title +
                    (rowIndex
                      ? ` ${sprintf(
                          /* translators: %d: tier number. */
                          __('(tier %d)', 'mbc-product-table'),
                          rowIndex + 1,
                        )}`
                      : ''),
                )
                .join(', '),
            )}
          </Notice>
        )}
        {missing.length > 0 ? (
          <Notice status="warning" isDismissible={false}>
            {sprintf(
              /* translators: %s: column names. */
              __(
                'Hidden from rate tables on the site until these are filled in: %s.',
                'mbc-product-table',
              ),
              missing.join(', '),
            )}
          </Notice>
        ) : (
          <p className="mbc-rate-details__status">
            <Icon icon={check} size={20} />
            <span>
              {__('All columns filled', 'mbc-product-table')}
              {boot.lastChanged &&
                ` · ${sprintf(
                  /* translators: %s: date and user, e.g. "Oct 7, 2026 · matchbox". */
                  __('Rates last changed %s', 'mbc-product-table'),
                  boot.lastChanged,
                )}`}
            </span>
          </p>
        )}
        {hasManaged && boot.emailMessage && (
          <Notice status="warning" isDismissible={false}>
            {boot.emailMessage}
          </Notice>
        )}

        <p className="mbc-rate-details__intro">
          {__('Fields come from the', 'mbc-product-table')}{' '}
          {boot.typeEditUrl ? (
            <a href={`${boot.typeEditUrl}${type.id}`}>{type.name}</a>
          ) : (
            <strong>{type.name}</strong>
          )}{' '}
          {__(
            'columns and change as soon as you pick another type.',
            'mbc-product-table',
          )}
          {hasManaged && (
            <>
              {' '}
              {__(
                'Fields marked “Managed rate” are usually updated on the',
                'mbc-product-table',
              )}{' '}
              {boot.ratesUrl ? (
                <a href={boot.ratesUrl}>
                  {__('Rates page', 'mbc-product-table')}
                </a>
              ) : (
                __('Rates page', 'mbc-product-table')
              )}
              .
            </>
          )}
        </p>

        <div className="mbc-rate-details__grid">
          {valueColumns.map((column) => (
            <ValueField
              key={column.id}
              column={column}
              value={displayValue(rows[0], column)}
              original={originalValue(0, column)}
              onChange={(value) => setText(0, column, value)}
            />
          ))}
        </div>

        {buttonColumns.map((column) => {
          const button = buttonValue(rows[0], column);
          return (
            <fieldset key={column.id} className="mbc-rate-details__button">
              <legend>{column.title}</legend>
              <div className="mbc-rate-details__button-grid">
                <TextControl
                  __next40pxDefaultSize
                  __nextHasNoMarginBottom
                  label={__('Label', 'mbc-product-table')}
                  value={button.text}
                  placeholder={column.label}
                  onChange={(text) => setButton(0, column, { text })}
                />
                <TextControl
                  __next40pxDefaultSize
                  __nextHasNoMarginBottom
                  type="url"
                  label={__('Link', 'mbc-product-table')}
                  value={button.url}
                  placeholder="https://"
                  onChange={(url) => setButton(0, column, { url })}
                />
              </div>
              <CheckboxControl
                __nextHasNoMarginBottom
                label={__('Open in a new tab', 'mbc-product-table')}
                checked={button.newWindow}
                onChange={(newWindow) => setButton(0, column, { newWindow })}
              />
            </fieldset>
          );
        })}

        <section
          className="mbc-rate-details__tiers"
          ref={tiersRef}
          aria-labelledby="mbc-tiers-heading"
        >
          <div className="mbc-rate-details__tiers-head">
            <h3 id="mbc-tiers-heading">
              {__('Balance tiers', 'mbc-product-table')}{' '}
              <span>{__('(optional)', 'mbc-product-table')}</span>
            </h3>
            <Button variant="secondary" onClick={addTier} ref={addTierRef}>
              {__('+ Add tier', 'mbc-product-table')}
            </Button>
          </div>
          <p className="mbc-rate-details__help">
            {__(
              'Add a tier when rates differ by balance. Each tier becomes a sub-row under this product on the site. The fields above are the first tier.',
              'mbc-product-table',
            )}
          </p>
          {rows.slice(1).map((row, i) => {
            const rowIndex = i + 1;
            const name = sprintf(
              /* translators: %d: tier number. */
              __('Tier %d', 'mbc-product-table'),
              rowIndex + 1,
            );
            return (
              <fieldset
                key={rowIndex}
                className="mbc-rate-details__tier"
                data-tier={rowIndex}
              >
                <legend>{name}</legend>
                <div className="mbc-rate-details__grid">
                  {valueColumns.map((column) => (
                    <ValueField
                      key={column.id}
                      column={column}
                      value={displayValue(row, column)}
                      original={originalValue(rowIndex, column)}
                      onChange={(value) => setText(rowIndex, column, value)}
                      labelSuffix={name}
                    />
                  ))}
                </div>
                {tierEmpty(row).length > 0 && (
                  <FieldNote tone="warning">
                    {sprintf(
                      /* translators: %s: column names. */
                      __(
                        'Empty in this tier, so blank on the site: %s',
                        'mbc-product-table',
                      ),
                      tierEmpty(row).join(', '),
                    )}
                  </FieldNote>
                )}
                <Button
                  variant="link"
                  isDestructive
                  onClick={() => removeTier(rowIndex)}
                  className="mbc-rate-details__remove"
                >
                  {sprintf(
                    /* translators: %s: tier name. */
                    __('Remove %s', 'mbc-product-table'),
                    name.toLowerCase(),
                  )}
                </Button>
              </fieldset>
            );
          })}
        </section>

        <HiddenFields typeId={typeId} rows={rows} columns={columns} />
      </>
    );
  }

  return (
    <div className="mbc-rate-details" ref={rootRef}>
      {body}

      {previewSlot &&
        createPortal(
          type && columns.length ? (
            <Preview type={type} title={title} rows={rows} missing={missing} />
          ) : (
            <p className="mbc-muted">
              {__('Pick a product type to see a preview.', 'mbc-product-table')}
            </p>
          ),
          previewSlot,
        )}

      {shownOnSlot &&
        createPortal(
          pages.length ? (
            <ul className="mbc-shown-on">
              {pages.map((page) => (
                <li key={page.url}>
                  <a href={page.url}>{page.title}</a>
                  {page.edit_url && (
                    <>
                      {' '}
                      <a href={page.edit_url} className="mbc-shown-on__edit">
                        {__('Edit', 'mbc-product-table')}
                        <span className="mbc-sr-only"> {page.title}</span>
                      </a>
                    </>
                  )}
                </li>
              ))}
            </ul>
          ) : (
            <p className="mbc-muted">
              {typeId
                ? __(
                    'No published page shows a Product Table for this type yet.',
                    'mbc-product-table',
                  )
                : __(
                    'Pick a product type to see where it shows.',
                    'mbc-product-table',
                  )}
            </p>
          ),
          shownOnSlot,
        )}
    </div>
  );
}

/**
 * A text, percent or currency field.
 *
 * @param {Object}   props             Props.
 * @param {Object}   props.column      Column.
 * @param {string}   props.value       Displayed value.
 * @param {string}   props.original    Value when the page loaded.
 * @param {Function} props.onChange    Change the value.
 * @param {string}   props.labelSuffix Tier name, for screen readers.
 * @return {Element} Field.
 */
function ValueField({ column, value, original, onChange, labelSuffix = '' }) {
  const message = validate(value, column.format);
  const unusual =
    !message && value !== original
      ? plausibility(value, original, column.format)
      : '';
  const noteId = `mbc-field-${column.id}-${labelSuffix.replace(/\W+/g, '')}`;
  return (
    <div className="mbc-rate-details__field">
      <AffixField
        format={column.format}
        className={message ? 'is-invalid' : ''}
        label={
          <>
            {column.title}
            {labelSuffix && (
              <span className="mbc-sr-only">, {labelSuffix}</span>
            )}
            {column.managed && (
              <>
                {' '}
                <Badge>{__('Managed rate', 'mbc-product-table')}</Badge>
              </>
            )}
          </>
        }
        value={value}
        onChange={onChange}
        aria-invalid={message ? true : undefined}
        aria-describedby={message || unusual ? noteId : undefined}
      />
      {(message || unusual) && (
        <FieldNote id={noteId} tone={message ? 'error' : 'warning'}>
          {message || unusual}
        </FieldNote>
      )}
    </div>
  );
}

/**
 * The fields save_meta_box_data() reads: product_attributes_data[rows][i][attrId].
 *
 * @param {Object} props Props.
 * @return {Element} Hidden inputs.
 */
function HiddenFields({ typeId, rows, columns }) {
  return (
    <div hidden>
      <input type="hidden" name="mbc_product_type" value={typeId} />
      {rows.map((row, i) =>
        columns.map((column) => {
          const base = `product_attributes_data[rows][${i}][${column.id}]`;
          if (column.data_type !== 'button') {
            return (
              <input
                key={`${i}-${column.id}`}
                type="hidden"
                name={base}
                value={storedValue(row, column)}
              />
            );
          }
          const button = buttonValue(row, column);
          return (
            <span key={`${i}-${column.id}`}>
              <input type="hidden" name={`${base}[text]`} value={button.text} />
              <input type="hidden" name={`${base}[url]`} value={button.url} />
              {button.newWindow && (
                <input type="hidden" name={`${base}[newWindow]`} value="1" />
              )}
            </span>
          );
        }),
      )}
    </div>
  );
}
