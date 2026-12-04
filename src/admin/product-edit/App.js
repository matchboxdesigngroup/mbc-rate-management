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
import { decodeEntities } from '@wordpress/html-entities';
import { Icon, check } from '@wordpress/icons';
import AffixField from '../shared/AffixField';
import Badge from '../shared/Badge';
import FieldNote from '../shared/FieldNote';
import { cleanInput, validate } from '../shared/values';
import Preview from './Preview';
import { buttonValue, displayValue, missingLabels, storedValue } from './rows';

// The ACF "Product Type" radio in the sidebar.
const TYPE_RADIO =
  '.acf-field[data-name="choose_product_type"] input[type="radio"]';

/**
 * Turn saved rows into editable state. Each row remembers which saved row it
 * came from (`__origin`, -1 for a new tier), so the save can compare against
 * the right tier after tiers are removed.
 *
 * @param {Object[]} rows Saved rows.
 * @return {Object[]} Rows keyed by attribute ID.
 */
function initialRows(rows) {
  return (rows.length ? rows : [{}]).map((row, i) => ({ ...row, __origin: i }));
}

/**
 * Decode the HTML entities WordPress leaves in term and post titles
 * ("Checking &amp; Savings"), since React escapes text again.
 *
 * @param {Object} type Product type from the server.
 * @return {Object} Type with decoded names.
 */
function decodeType(type) {
  return {
    ...type,
    name: decodeEntities(type.name || ''),
    mbc_table: {
      ...type.mbc_table,
      title_label: decodeEntities(type.mbc_table?.title_label || ''),
      columns: (type.mbc_table?.columns || []).map((column) => ({
        ...column,
        title: decodeEntities(column.title),
        label: decodeEntities(column.label),
      })),
    },
  };
}

/**
 * Decode every preloaded type.
 *
 * @param {Object} types Types keyed by ID.
 * @return {Object} Decoded types.
 */
function decodeTypes(types) {
  const decoded = {};
  Object.keys(types || {}).forEach((id) => {
    decoded[id] = decodeType(types[id]);
  });
  return decoded;
}

export default function App({ boot }) {
  const [typeId, setTypeId] = useState(() => {
    const checked = document.querySelector(`${TYPE_RADIO}:checked`);
    return checked ? Number(checked.value) : boot.typeId;
  });
  const [types, setTypes] = useState(() => decodeTypes(boot.types));
  const [loadError, setLoadError] = useState('');
  const [rows, setRows] = useState(() => initialRows(boot.rows));
  const [title, setTitle] = useState(
    () => document.getElementById('title')?.value || '',
  );
  const [focusTier, setFocusTier] = useState(null);
  // Why the last Update was stopped: 'invalid', 'loading' or ''.
  const [blocked, setBlocked] = useState('');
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

  // A load error belongs to the type that failed; switching type clears it.
  useEffect(() => {
    setLoadError('');
  }, [typeId]);

  // Load the type's columns as soon as it's picked.
  useEffect(() => {
    if (!typeId || types[typeId]) {
      return;
    }
    let cancelled = false;
    apiFetch({
      path: `/wp/v2/product-type/${typeId}?_fields=id,name,mbc_table`,
    })
      .then((type) => {
        if (!cancelled) {
          setTypes((current) => ({ ...current, [typeId]: decodeType(type) }));
        }
      })
      .catch((error) => {
        if (!cancelled) {
          setLoadError(
            error?.message ||
              __(
                'The fields for this product type could not be loaded.',
                'mbc-rate-management',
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

  // The value a field had when the page loaded.
  const loadedRow = (row) =>
    row.__origin >= 0 && boot.rows[row.__origin] ? boot.rows[row.__origin] : {};

  // Managed rates the user changed into something that can't be saved. The
  // save would keep the old value, so stop the form instead of losing the
  // edit quietly. Values nobody touched (even odd legacy ones) don't block.
  const invalid = [];
  rows.forEach((row, rowIndex) =>
    valueColumns.forEach((column) => {
      const value = displayValue(row, column);
      if (
        column.managed &&
        value !== displayValue(loadedRow(row), column) &&
        validate(value, column.format)
      ) {
        invalid.push({ rowIndex, column });
      }
    }),
  );

  // While the type's fields are loading or failed to load, they aren't in the
  // form, so the save would skip the rate details.
  const fieldsMissing = Boolean(typeId) && (!type || Boolean(loadError));

  const guard = useRef({});
  guard.current = { invalid, fieldsMissing, dirty };

  useEffect(() => {
    const form = document.getElementById('post');
    if (!form) {
      return undefined;
    }
    const stop = (event, reason) => {
      event.preventDefault();
      event.stopImmediatePropagation();
      setBlocked(reason);
      rootRef.current?.scrollIntoView({ block: 'nearest' });
    };
    // Capture phase, so this runs before WP disables the buttons.
    const onSubmit = (event) => {
      const { invalid: bad, fieldsMissing: missingFields } = guard.current;
      if (bad.length) {
        stop(event, 'invalid');
        rootRef.current?.querySelector('[aria-invalid="true"]')?.focus();
        return;
      }
      if (missingFields && guard.current.dirty) {
        stop(event, 'loading');
        return;
      }
      submitting.current = true;
    };
    // Without ACF, a submit another script cancels isn't a save, so keep
    // warning before leaving. With ACF, the first submit is always held
    // while ACF validates, and a failed validation resets the flag below.
    const onSubmitted = (event) => {
      if (event.defaultPrevented && !window.acf) {
        submitting.current = false;
      }
    };
    const onValidationFailed = () => {
      submitting.current = false;
    };
    form.addEventListener('submit', onSubmit, true);
    form.addEventListener('submit', onSubmitted);
    window.acf?.addAction?.('validation_failure', onValidationFailed);
    return () => {
      form.removeEventListener('submit', onSubmit, true);
      form.removeEventListener('submit', onSubmitted);
      window.acf?.removeAction?.('validation_failure', onValidationFailed);
    };
  }, []);

  useEffect(() => {
    if (
      (blocked === 'invalid' && !invalid.length) ||
      (blocked === 'loading' && !fieldsMissing)
    ) {
      setBlocked('');
    }
  }, [blocked, invalid.length, fieldsMissing]);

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
    setRows((current) => [...current, { __origin: -1 }]);
    setFocusTier(rows.length);
  };

  const removeTier = (rowIndex) => {
    setRows((current) => current.filter((row, i) => i !== rowIndex));
    addTierRef.current?.focus();
  };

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

  const loadingBlocked = blocked === 'loading' && (
    <Notice status="error" isDismissible={false}>
      {__(
        'Not saved. The rate details for this product type haven’t loaded, so your changes would be lost. Wait for them to load, or pick the type again.',
        'mbc-rate-management',
      )}
    </Notice>
  );

  let body;
  if (!typeId) {
    body = (
      <p>
        {__(
          'Choose a product type in the sidebar to see its fields.',
          'mbc-rate-management',
        )}
      </p>
    );
  } else if (loadError) {
    body = (
      <>
        {loadingBlocked}
        <Notice status="error" isDismissible={false}>
          {loadError}
        </Notice>
      </>
    );
  } else if (!type) {
    body = (
      <>
        {loadingBlocked}
        <p className="mbc-rate-details__loading">
          <Spinner /> {__('Loading fields…', 'mbc-rate-management')}
        </p>
      </>
    );
  } else if (!columns.length) {
    body = (
      <p>
        {__('This product type has no attributes yet.', 'mbc-rate-management')}
      </p>
    );
  } else {
    body = (
      <>
        {blocked === 'invalid' && invalid.length > 0 && (
          <Notice status="error" isDismissible={false}>
            {sprintf(
              /* translators: %s: field names. */
              __('Not saved. Fix these rates first: %s.', 'mbc-rate-management'),
              invalid
                .map(
                  ({ rowIndex, column }) =>
                    column.title +
                    (rowIndex
                      ? ` ${sprintf(
                          /* translators: %d: tier number. */
                          __('(tier %d)', 'mbc-rate-management'),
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
                'Fill out all rates to show on site: %s.',
                'mbc-rate-management',
              ),
              missing.join(', '),
            )}
          </Notice>
        ) : (
          <p className="mbc-rate-details__status">
            <Icon icon={check} size={20} />
            <span>
              {__('All columns filled', 'mbc-rate-management')}
              {boot.lastChanged &&
                ` · ${sprintf(
                  /* translators: %s: date and user, e.g. "Oct 7, 2026 · matchbox". */
                  __('Rates last changed %s', 'mbc-rate-management'),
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
          {__('Fields come from the', 'mbc-rate-management')}{' '}
          {boot.typeEditUrl ? (
            <a href={`${boot.typeEditUrl}${type.id}`}>{type.name}</a>
          ) : (
            <strong>{type.name}</strong>
          )}{' '}
          {__(
            'columns and change as soon as you pick another type.',
            'mbc-rate-management',
          )}
          {hasManaged && (
            <>
              {' '}
              {__(
                'Fields marked “Managed rate” are usually updated on the',
                'mbc-rate-management',
              )}{' '}
              {boot.ratesUrl ? (
                <a href={boot.ratesUrl}>
                  {__('Rates page', 'mbc-rate-management')}
                </a>
              ) : (
                __('Rates page', 'mbc-rate-management')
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
                  label={__('Label', 'mbc-rate-management')}
                  value={button.text}
                  placeholder={column.label}
                  onChange={(text) => setButton(0, column, { text })}
                />
                <TextControl
                  __next40pxDefaultSize
                  __nextHasNoMarginBottom
                  type="url"
                  label={__('Link', 'mbc-rate-management')}
                  value={button.url}
                  placeholder="https://"
                  onChange={(url) => setButton(0, column, { url })}
                />
              </div>
              <CheckboxControl
                __nextHasNoMarginBottom
                label={__('Open in a new tab', 'mbc-rate-management')}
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
              {__('Balance tiers', 'mbc-rate-management')}{' '}
              <span>{__('(optional)', 'mbc-rate-management')}</span>
            </h3>
            <Button variant="secondary" onClick={addTier} ref={addTierRef}>
              {__('+ Add tier', 'mbc-rate-management')}
            </Button>
          </div>
          <p className="mbc-rate-details__help">
            {__(
              'Add a tier when rates differ by balance. Each tier becomes a sub-row under this product on the site. The fields above are the first tier.',
              'mbc-rate-management',
            )}
          </p>
          {rows.slice(1).map((row, i) => {
            const rowIndex = i + 1;
            const name = sprintf(
              /* translators: %d: tier number. */
              __('Tier %d', 'mbc-rate-management'),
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
                        'mbc-rate-management',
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
                    __('Remove %s', 'mbc-rate-management'),
                    name.toLowerCase(),
                  )}
                </Button>
              </fieldset>
            );
          })}
        </section>

        <HiddenFields
          typeId={typeId}
          rows={rows}
          columns={columns}
          loadedRow={loadedRow}
        />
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
              {__('Pick a product type to see a preview.', 'mbc-rate-management')}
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
                        {__('Edit', 'mbc-rate-management')}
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
                    'mbc-rate-management',
                  )
                : __(
                    'Pick a product type to see where it shows.',
                    'mbc-rate-management',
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
 * @param {Function} props.onChange    Change the value.
 * @param {string}   props.labelSuffix Tier name, for screen readers.
 * @return {Element} Field.
 */
function ValueField({ column, value, onChange, labelSuffix = '' }) {
  const message = validate(value, column.format);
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
                <Badge>{__('Managed rate', 'mbc-rate-management')}</Badge>
              </>
            )}
          </>
        }
        value={value}
        onChange={onChange}
        aria-invalid={message ? true : undefined}
        aria-describedby={message ? noteId : undefined}
      />
      {message && (
        <FieldNote id={noteId} tone="error">
          {message}
        </FieldNote>
      )}
    </div>
  );
}

/**
 * The fields save_meta_box_data() reads: product_attributes_data[rows][i][attrId].
 *
 * Also posts, per tier, which saved tier it came from (`mbc_row_origin`) and
 * each managed rate as it was loaded (`mbc_loaded`), so the save can leave
 * rates it didn't change alone, even if the Rates page changed them since.
 *
 * @param {Object}   props           Props.
 * @param {number}   props.typeId    Product type ID.
 * @param {Object[]} props.rows      Rows.
 * @param {Object[]} props.columns   Columns.
 * @param {Function} props.loadedRow The saved row a row came from.
 * @return {Element} Hidden inputs.
 */
function HiddenFields({ typeId, rows, columns, loadedRow }) {
  return (
    <div hidden>
      <input type="hidden" name="mbc_product_type" value={typeId} />
      {rows.map((row, i) => (
        <input
          key={`origin-${i}`}
          type="hidden"
          name={`mbc_row_origin[${i}]`}
          value={row.__origin ?? -1}
        />
      ))}
      {rows.map((row, i) =>
        columns.map((column) => {
          const base = `product_attributes_data[rows][${i}][${column.id}]`;
          if (column.data_type !== 'button') {
            const loaded = loadedRow(row)[column.id];
            return (
              <span key={`${i}-${column.id}`}>
                <input
                  type="hidden"
                  name={base}
                  value={storedValue(row, column)}
                />
                {column.managed && (
                  <input
                    type="hidden"
                    name={`mbc_loaded[${i}][${column.id}]`}
                    value={typeof loaded === 'string' ? loaded : ''}
                  />
                )}
              </span>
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
