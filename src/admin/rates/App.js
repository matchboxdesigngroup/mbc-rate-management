import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { Button, Notice, Spinner, TabPanel } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import AffixField from '../shared/AffixField';
import Badge from '../shared/Badge';
import {
  apyBelowRate,
  cleanInput,
  findApyPair,
  toDisplay,
  validate,
} from '../shared/values';

const cellKey = (product, row, attr) => `${product}:${row}:${attr}`;

/**
 * Index every editable cell across all types, keyed by product:row:attr.
 * A product in two types shares its cells, so edits show in both tabs.
 *
 * @param {Object[]} types Types from the server.
 * @return {Map} Cells.
 */
function indexCells(types) {
  const cells = new Map();
  types.forEach((type) => {
    type.products.forEach((product) => {
      product.rows.forEach((row, rowIndex) => {
        type.columns.forEach((column) => {
          const key = cellKey(product.id, rowIndex, column.id);
          if (!cells.has(key)) {
            const stored = row[column.id] ?? '';
            cells.set(key, {
              key,
              product: product.id,
              productTitle: product.title,
              row: rowIndex,
              attr: column.id,
              column,
              stored,
              original: toDisplay(stored, column.format),
            });
          }
        });
      });
    });
  });
  return cells;
}

/**
 * How a value reads in the change summary.
 *
 * @param {string} value  Displayed value.
 * @param {string} format Column format.
 * @return {string} Text.
 */
function summaryValue(value, format) {
  if (value === '') {
    return __('empty', 'mbc-product-table');
  }
  if (format === 'percent') {
    return `${value}%`;
  }
  if (format === 'currency') {
    return `$${value}`;
  }
  return value;
}

export default function App({ boot }) {
  const [types, setTypes] = useState(boot.types);
  const [email, setEmail] = useState(boot.email);
  const [edits, setEdits] = useState({});
  const [serverErrors, setServerErrors] = useState({});
  const [notice, setNotice] = useState(null);
  const [busy, setBusy] = useState(false);
  const noticeRef = useRef();

  // The bar is at the bottom; bring the publish result into view.
  useEffect(() => {
    if (notice) {
      noticeRef.current?.scrollIntoView({
        block: 'nearest',
        behavior: 'smooth',
      });
    }
  }, [notice]);

  const cells = useMemo(() => indexCells(types), [types]);

  const valueOf = (key) =>
    key in edits ? edits[key] : cells.get(key)?.original ?? '';

  const changes = useMemo(
    () =>
      Object.entries(edits)
        .filter(
          ([key, value]) => cells.has(key) && value !== cells.get(key).original,
        )
        .map(([key, value]) => ({ ...cells.get(key), value })),
    [edits, cells],
  );

  const errors = useMemo(() => {
    const found = {};
    changes.forEach((change) => {
      const message = validate(change.value, change.column.format);
      if (message) {
        found[change.key] = message;
      }
    });
    return found;
  }, [changes]);

  const hasErrors = Object.keys(errors).length > 0;
  const dirty = changes.length > 0;

  // Warn before leaving with unpublished changes.
  useEffect(() => {
    if (!dirty) {
      return undefined;
    }
    const warn = (event) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);

  const setValue = (key, value, format) => {
    setEdits((current) => ({ ...current, [key]: cleanInput(value, format) }));
    setServerErrors((current) => {
      if (!(key in current)) {
        return current;
      }
      const next = { ...current };
      delete next[key];
      return next;
    });
  };

  const discard = () => {
    setEdits({});
    setServerErrors({});
    setNotice(null);
  };

  const publish = async () => {
    setBusy(true);
    setNotice(null);
    try {
      const response = await apiFetch({
        path: '/mbc/v1/rates',
        method: 'POST',
        data: {
          changes: changes.map((change) => ({
            product: change.product,
            row: change.row,
            attr: change.attr,
            value: change.value,
            was:
              typeof change.stored === 'string'
                ? change.stored
                : String(change.stored),
          })),
        },
      });

      setTypes(response.types);
      setEdits({});
      setServerErrors({});

      let message = sprintf(
        /* translators: %d: number of rates. */
        _n(
          '%d rate change published.',
          '%d rate changes published.',
          response.changed,
          'mbc-product-table',
        ),
        response.changed,
      );
      if (response.email.sent) {
        message += ` ${__(
          'One summary email sent to notification recipients.',
          'mbc-product-table',
        )}`;
      }
      setNotice({
        status:
          response.email.sent || !response.changed ? 'success' : 'warning',
        message,
        detail: response.email.sent ? '' : response.email.message,
      });
    } catch (error) {
      const found = {};
      (error?.data?.errors || []).forEach((item) => {
        found[cellKey(item.product, item.row, item.attr)] = item.message;
      });
      setServerErrors(found);
      setNotice({
        status: 'error',
        message:
          error?.message ||
          __('The rates could not be published.', 'mbc-product-table'),
      });
    } finally {
      setBusy(false);
    }

    // Email settings may have changed in another tab.
    apiFetch({ path: '/mbc/v1/rates' })
      .then((response) => setEmail(response.email))
      .catch(() => {});
  };

  if (!types.length) {
    return (
      <Notice status="info" isDismissible={false}>
        {__(
          'No product type has a managed rate column yet. Mark an attribute as a managed rate and add it to a product type.',
          'mbc-product-table',
        )}
      </Notice>
    );
  }

  const tabs = types.map((type) => {
    const tabChanges = changes.filter(
      (change) =>
        type.products.some((product) => product.id === change.product) &&
        type.columns.some((column) => column.id === change.attr),
    ).length;
    let title = `${type.name} (${type.products.length})`;
    if (tabChanges) {
      /* translators: %d: number of unpublished changes. */
      title += ` · ${sprintf(
        __('%d changed', 'mbc-product-table'),
        tabChanges,
      )}`;
    }
    return { name: String(type.id), title, type };
  });

  return (
    <div className="mbc-rates">
      <p className="mbc-rates__intro">
        {__(
          'Only attributes marked “Managed rate” appear here. Changes go live together when you publish.',
          'mbc-product-table',
        )}
      </p>

      {!email.ready && (
        <Notice
          status="warning"
          isDismissible={false}
          className="mbc-rates__notice"
        >
          {email.message}{' '}
          {email.settings_url && (
            <a href={email.settings_url}>
              {__('Open email settings', 'mbc-product-table')}
            </a>
          )}
        </Notice>
      )}

      <div ref={noticeRef}>
        {notice && (
          <Notice
            status={notice.status}
            onRemove={() => setNotice(null)}
            className="mbc-rates__notice"
            politeness={notice.status === 'error' ? 'assertive' : 'polite'}
          >
            <strong>{notice.message}</strong>
            {notice.detail && <> {notice.detail}</>}
          </Notice>
        )}
      </div>

      <TabPanel
        className="mbc-rates__tabs"
        tabs={tabs}
        initialTabName={String(
          (types.find((type) => type.products.length) || types[0]).id,
        )}
      >
        {(tab) => (
          <RatesTable
            type={tab.type}
            valueOf={valueOf}
            cells={cells}
            errors={{ ...errors, ...serverErrors }}
            setValue={setValue}
            disabled={busy}
          />
        )}
      </TabPanel>

      {boot.attributesUrl && (
        <p className="mbc-rates__footer">
          {__(
            'Need a different column here? Mark the attribute as a managed rate in',
            'mbc-product-table',
          )}{' '}
          <a href={boot.attributesUrl}>
            {__('Product attributes', 'mbc-product-table')}
          </a>
          .
        </p>
      )}

      {dirty && (
        <div
          className="mbc-rates__bar"
          role="region"
          aria-label={__('Unpublished changes', 'mbc-product-table')}
        >
          <div className="mbc-rates__bar-text">
            <strong>
              {sprintf(
                /* translators: %d: number of changes. */
                _n(
                  '%d unpublished change',
                  '%d unpublished changes',
                  changes.length,
                  'mbc-product-table',
                ),
                changes.length,
              )}
            </strong>
            <span>
              {changes
                .slice(0, 3)
                .map(
                  (change) =>
                    `${change.productTitle} ${change.column.label}${
                      change.row ? ` (tier ${change.row + 1})` : ''
                    } ${summaryValue(
                      change.original,
                      change.column.format,
                    )} → ${summaryValue(change.value, change.column.format)}`,
                )
                .join(' · ')}
              {changes.length > 3 &&
                ` · ${sprintf(
                  /* translators: %d: number of other changes. */
                  __('+%d more', 'mbc-product-table'),
                  changes.length - 3,
                )}`}
            </span>
            {hasErrors && (
              <span className="mbc-field-note mbc-field-note--error">
                {__(
                  'Fix the highlighted rates to publish.',
                  'mbc-product-table',
                )}
              </span>
            )}
          </div>
          <div className="mbc-rates__bar-actions">
            {busy && <Spinner />}
            <Button
              __next40pxDefaultSize
              variant="secondary"
              onClick={discard}
              disabled={busy}
            >
              {__('Discard', 'mbc-product-table')}
            </Button>
            <Button
              __next40pxDefaultSize
              variant="primary"
              onClick={publish}
              disabled={busy || hasErrors}
              accessibleWhenDisabled
            >
              {__('Publish rates', 'mbc-product-table')}
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}

/**
 * One product type's products and managed rates.
 *
 * @param {Object} props Props.
 * @return {Element} Table.
 */
function RatesTable({ type, valueOf, cells, errors, setValue, disabled }) {
  const pair = findApyPair(type.columns);
  const editable = new Set(type.columns.map((column) => column.id));

  if (!type.products.length) {
    return (
      <p className="mbc-rates__empty">
        {__('No products of this type yet.', 'mbc-product-table')}
      </p>
    );
  }

  // Visible columns the product's first row must have to show on the site.
  const missingFor = (product) =>
    type.checked
      .filter((column) => {
        const key = cellKey(product.id, 0, column.id);
        const value = editable.has(column.id)
          ? valueOf(key)
          : product.rows[0]?.[column.id] ?? '';
        return String(value).trim() === '';
      })
      .map((column) => column.label);

  return (
    <div
      className="mbc-rates__scroll"
      role="region"
      tabIndex={0}
      aria-label={sprintf(
        /* translators: %s: product type name. */
        __('%s rates', 'mbc-product-table'),
        type.name,
      )}
    >
      <table className="widefat mbc-rates__table">
        <thead>
          <tr>
            <th scope="col">{__('Product', 'mbc-product-table')}</th>
            {type.columns.map((column) => (
              <th scope="col" key={column.id} className="mbc-rates__rate-col">
                {column.label}
                {!column.visible && (
                  <span className="mbc-rates__col-note">
                    {__('Hidden on site', 'mbc-product-table')}
                  </span>
                )}
              </th>
            ))}
            <th scope="col" className="mbc-rates__changed-col">
              {__('Last changed', 'mbc-product-table')}
            </th>
          </tr>
        </thead>
        {type.products.map((product) => {
          const missing = missingFor(product);
          return (
            <tbody key={product.id} className="mbc-rates__product">
              {product.rows.map((row, rowIndex) => (
                <tr
                  key={rowIndex}
                  className={rowIndex ? 'mbc-rates__tier' : undefined}
                >
                  <th scope="row">
                    {rowIndex === 0 ? (
                      <div className="mbc-rates__name">
                        {product.edit_url ? (
                          <a href={product.edit_url}>{product.title}</a>
                        ) : (
                          <span>{product.title}</span>
                        )}
                        {product.status && (
                          <Badge tone="info">{product.status}</Badge>
                        )}
                        {missing.length > 0 && (
                          <span className="mbc-rates__missing">
                            <Badge tone="warning">
                              {__(
                                'Missing rates · hidden on site',
                                'mbc-product-table',
                              )}
                            </Badge>
                            <span className="mbc-field-note">
                              {sprintf(
                                /* translators: %s: column names. */
                                __('Fill in: %s', 'mbc-product-table'),
                                missing.join(', '),
                              )}
                            </span>
                          </span>
                        )}
                      </div>
                    ) : (
                      <span className="mbc-rates__tier-name">
                        {sprintf(
                          /* translators: %d: tier number. */
                          __('Tier %d', 'mbc-product-table'),
                          rowIndex + 1,
                        )}
                      </span>
                    )}
                  </th>
                  {type.columns.map((column) => (
                    <td key={column.id}>
                      <RateCell
                        cell={cells.get(
                          cellKey(product.id, rowIndex, column.id),
                        )}
                        value={valueOf(
                          cellKey(product.id, rowIndex, column.id),
                        )}
                        error={errors[cellKey(product.id, rowIndex, column.id)]}
                        lowApy={
                          pair &&
                          column.id === pair.apy.id &&
                          apyBelowRate(
                            valueOf(cellKey(product.id, rowIndex, pair.apy.id)),
                            valueOf(
                              cellKey(product.id, rowIndex, pair.rate.id),
                            ),
                          )
                        }
                        setValue={setValue}
                        disabled={disabled}
                      />
                    </td>
                  ))}
                  <td className="mbc-rates__changed">
                    {rowIndex === 0 ? product.last_changed.label : ''}
                  </td>
                </tr>
              ))}
            </tbody>
          );
        })}
      </table>
    </div>
  );
}

/**
 * One rate input with its "was" note and messages.
 *
 * @param {Object} props Props.
 * @return {Element} Cell contents.
 */
function RateCell({ cell, value, error, lowApy, setValue, disabled }) {
  const changed = value !== cell.original;
  const { column } = cell;
  const label = [
    column.label,
    cell.productTitle,
    cell.row
      ? sprintf(
          /* translators: %d: tier number. */
          __('tier %d', 'mbc-product-table'),
          cell.row + 1,
        )
      : '',
  ]
    .filter(Boolean)
    .join(', ');
  const noteId = `mbc-note-${cell.key.replace(/:/g, '-')}`;

  return (
    <>
      <AffixField
        format={column.format}
        className={`${changed ? 'is-changed' : ''} ${
          error ? 'is-invalid' : ''
        }`}
        label={label}
        hideLabelFromVision
        value={value}
        placeholder={column.format === 'percent' ? '0.00' : ''}
        onChange={(next) => setValue(cell.key, next, column.format)}
        disabled={disabled}
        aria-invalid={error ? true : undefined}
        aria-describedby={changed || error || lowApy ? noteId : undefined}
      />
      <div id={noteId}>
        {changed && (
          <p className="mbc-field-note">
            {sprintf(
              /* translators: %s: previous value. */
              __('was %s', 'mbc-product-table'),
              cell.original === ''
                ? __('empty', 'mbc-product-table')
                : summaryValue(cell.original, column.format),
            )}
          </p>
        )}
        {error && (
          <p className="mbc-field-note mbc-field-note--error">{error}</p>
        )}
        {lowApy && !error && (
          <p className="mbc-field-note mbc-field-note--warning">
            {__('APY is usually ≥ the interest rate', 'mbc-product-table')}
          </p>
        )}
      </div>
    </>
  );
}
