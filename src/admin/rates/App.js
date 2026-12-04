import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import {
  Button,
  Modal,
  Notice,
  Spinner,
  TabPanel,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import AffixField from '../shared/AffixField';
import Badge from '../shared/Badge';
import FieldNote from '../shared/FieldNote';
import {
  apyBelowRate,
  cleanInput,
  findApyPair,
  toDisplay,
  toStored,
  validate,
} from '../shared/values';

const cellKey = (product, row, attr) => `${product}:${row}:${attr}`;

/**
 * Whether two displayed values save as the same thing ("4.2" and "4.20").
 *
 * @param {string} a      Value.
 * @param {string} b      Value.
 * @param {string} format Column format.
 * @return {boolean} Whether they're the same.
 */
const sameValue = (a, b, format) =>
  a === b || toStored(a, format) === toStored(b, format);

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
              tier: product.fingerprints?.[rowIndex] ?? '',
            });
          }
        });
      });
    });
  });
  return cells;
}

/**
 * How a value reads in summaries.
 *
 * @param {string} value  Displayed value.
 * @param {string} format Column format.
 * @return {string} Text.
 */
function summaryValue(value, format) {
  if (value === '') {
    return __('empty', 'mbc-rate-management');
  }
  if (format === 'percent') {
    return `${value}%`;
  }
  if (format === 'currency') {
    return `$${value}`;
  }
  return value;
}

/**
 * One change's product and rate as text.
 *
 * @param {Object} change Change.
 * @return {string} Text.
 */
function changeName(change) {
  return `${change.productTitle} ${change.column.label}${
    change.row
      ? ` ${sprintf(
          /* translators: %d: tier number. */
          __('(tier %d)', 'mbc-rate-management'),
          change.row + 1,
        )}`
      : ''
  }`;
}

/**
 * The tab to open: the one named in the URL (?tab=ID), else the first
 * product type that has products.
 *
 * @param {Object[]} types Types.
 * @return {string} Tab name.
 */
function initialTab(types) {
  let fromUrl = '';
  try {
    fromUrl = new URL(window.location.href).searchParams.get('tab') || '';
  } catch (e) {}
  if (types.some((type) => String(type.id) === fromUrl)) {
    return fromUrl;
  }
  return String((types.find((type) => type.products.length) || types[0]).id);
}

export default function App({ boot }) {
  const [types, setTypes] = useState(boot.types);
  const [email, setEmail] = useState(boot.email);
  const [edits, setEdits] = useState({});
  const [serverErrors, setServerErrors] = useState({});
  const [notice, setNotice] = useState(null);
  const [busy, setBusy] = useState(false);
  const [confirming, setConfirming] = useState(false);
  const noticeRef = useRef();

  // Bring the result into view and focus it: the bar that had focus is gone.
  useEffect(() => {
    if (notice && noticeRef.current) {
      noticeRef.current.scrollIntoView({
        block: 'nearest',
        behavior: 'smooth',
      });
      noticeRef.current.focus({ preventScroll: true });
    }
  }, [notice]);

  // On narrow screens the tabs scroll sideways: show the selected one.
  useEffect(() => {
    document
      .querySelector('.mbc-rates__tabs [role="tab"][aria-selected="true"]')
      ?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }, []);

  const cells = useMemo(() => indexCells(types), [types]);

  const valueOf = (key) =>
    key in edits ? edits[key] : cells.get(key)?.original ?? '';

  const changes = useMemo(
    () =>
      Object.entries(edits)
        .filter(
          ([key, value]) =>
            cells.has(key) &&
            !sameValue(
              value,
              cells.get(key).original,
              cells.get(key).column.format,
            ),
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
    const saved = edits;
    const count = changes.length;
    setEdits({});
    setServerErrors({});
    setNotice({
      status: 'info',
      message: sprintf(
        /* translators: %d: number of changes. */
        _n(
          '%d change discarded.',
          '%d changes discarded.',
          count,
          'mbc-rate-management',
        ),
        count,
      ),
      actions: [
        {
          label: __('Undo', 'mbc-rate-management'),
          onClick: () => {
            // Edits made since the discard win over the restored ones.
            setEdits((current) => ({ ...saved, ...current }));
            // A new notice keeps focus off the page body.
            setNotice({
              status: 'info',
              message: __('Changes restored.', 'mbc-rate-management'),
            });
          },
        },
      ],
    });
  };

  const publish = async () => {
    setConfirming(false);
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
            was: String(change.stored),
            tier: change.tier,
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
          'mbc-rate-management',
        ),
        response.changed,
      );
      if (response.email.sent) {
        message += ` ${sprintf(
          /* translators: %d: number of email recipients. */
          _n(
            'Summary email sent to %d recipient.',
            'Summary email sent to %d recipients.',
            response.email.recipients,
            'mbc-rate-management',
          ),
          response.email.recipients,
        )}`;
      }
      setNotice({
        status:
          response.email.sent || !response.changed ? 'success' : 'warning',
        message,
        detail: response.email.sent ? '' : response.email.message,
      });
    } catch (error) {
      const items = error?.data?.errors || [];
      const stale = items.some((item) => item.code === 'stale');
      const found = {};
      items
        .filter((item) => item.code !== 'stale')
        .forEach((item) => {
          found[cellKey(item.product, item.row, item.attr)] = item.message;
        });

      // Someone else changed rates since the page loaded: load the latest
      // saved values, keeping these edits on top, so publishing again works
      // without a reload.
      if (stale) {
        try {
          const fresh = await apiFetch({ path: '/mbc/v1/rates' });
          setTypes(fresh.types);
          setEmail(fresh.email);
        } catch (e) {}
      }

      setServerErrors(found);
      setNotice({
        status: 'error',
        message: stale
          ? __(
              'Nothing was published: some rates were changed by someone else since you loaded this page. The latest saved values now show under “was”, and your edits are kept. Check them and publish again.',
              'mbc-rate-management',
            )
          : error?.message ||
            __('The rates could not be published.', 'mbc-rate-management'),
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
          'mbc-rate-management',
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
    const inTab = (key) => {
      const cell = cells.get(key);
      return (
        cell &&
        type.products.some((product) => product.id === cell.product) &&
        type.columns.some((column) => column.id === cell.attr)
      );
    };
    const tabErrors = Object.keys({ ...errors, ...serverErrors }).filter(
      inTab,
    ).length;
    let title = `${type.name} (${type.products.length})`;
    if (tabChanges) {
      title += ` · ${sprintf(
        /* translators: %d: number of unpublished changes. */
        __('%d changed', 'mbc-rate-management'),
        tabChanges,
      )}`;
    }
    if (tabErrors) {
      title += ` · ${sprintf(
        /* translators: %d: number of rates with errors. */
        _n('%d to fix', '%d to fix', tabErrors, 'mbc-rate-management'),
        tabErrors,
      )}`;
    }
    return { name: String(type.id), title, type };
  });

  // Keep the open tab in the URL, so a reload or a link comes back to it.
  const rememberTab = (name) => {
    try {
      const url = new URL(window.location.href);
      url.searchParams.set('tab', name);
      window.history.replaceState(null, '', url);
    } catch (e) {}
  };

  return (
    <div className="mbc-rates">
      <p className="mbc-rates__intro">
        {__(
          'Only attributes marked “Managed rate” appear here. Changes go live together when you publish.',
          'mbc-rate-management',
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
              {__('Open email settings', 'mbc-rate-management')}
            </a>
          )}
        </Notice>
      )}

      <div ref={noticeRef} tabIndex={-1} className="mbc-rates__result">
        {notice && (
          <Notice
            status={notice.status}
            onRemove={() => setNotice(null)}
            className="mbc-rates__notice"
            politeness={notice.status === 'error' ? 'assertive' : 'polite'}
            actions={notice.actions}
          >
            <strong>{notice.message}</strong>
            {notice.detail && <> {notice.detail}</>}
          </Notice>
        )}
      </div>

      <TabPanel
        className="mbc-rates__tabs"
        tabs={tabs}
        initialTabName={initialTab(types)}
        onSelect={rememberTab}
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
            'mbc-rate-management',
          )}{' '}
          <a href={boot.attributesUrl}>
            {__('Product attributes', 'mbc-rate-management')}
          </a>
          .
        </p>
      )}

      {dirty && (
        <div
          className="mbc-rates__bar"
          role="region"
          aria-label={__('Unpublished changes', 'mbc-rate-management')}
        >
          <div className="mbc-rates__bar-text">
            <strong>
              {sprintf(
                /* translators: %d: number of changes. */
                _n(
                  '%d unpublished change',
                  '%d unpublished changes',
                  changes.length,
                  'mbc-rate-management',
                ),
                changes.length,
              )}
            </strong>
            <span>
              {changes
                .slice(0, 3)
                .map(
                  (change) =>
                    `${changeName(change)} ${summaryValue(
                      change.original,
                      change.column.format,
                    )} → ${summaryValue(change.value, change.column.format)}`,
                )
                .join(' · ')}
              {changes.length > 3 &&
                ` · ${sprintf(
                  /* translators: %d: number of other changes. */
                  __('+%d more', 'mbc-rate-management'),
                  changes.length - 3,
                )}`}
            </span>
            {hasErrors && (
              <FieldNote tone="error">
                {__(
                  'Fix the highlighted rates to publish.',
                  'mbc-rate-management',
                )}
              </FieldNote>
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
              {__('Discard', 'mbc-rate-management')}
            </Button>
            <Button
              __next40pxDefaultSize
              variant="primary"
              onClick={() => setConfirming(true)}
              disabled={busy || hasErrors}
              accessibleWhenDisabled
            >
              {__('Publish rates…', 'mbc-rate-management')}
            </Button>
          </div>
        </div>
      )}

      {confirming && (
        <ConfirmModal
          changes={changes}
          emailReady={email.ready}
          onConfirm={publish}
          onCancel={() => setConfirming(false)}
        />
      )}
    </div>
  );
}

/**
 * Lists every change before publishing.
 *
 * @param {Object}   props           Props.
 * @param {Object[]} props.changes    Changes.
 * @param {boolean}  props.emailReady Whether the summary email goes out.
 * @param {Function} props.onConfirm Publish.
 * @param {Function} props.onCancel  Keep editing.
 * @return {Element} Modal.
 */
function ConfirmModal({ changes, emailReady, onConfirm, onCancel }) {
  return (
    <Modal
      title={__('Publish these rates?', 'mbc-rate-management')}
      onRequestClose={onCancel}
      className="mbc-rates__confirm"
    >
      <p>
        {emailReady
          ? __(
              'They go live on the site right away, and one summary email is sent.',
              'mbc-rate-management',
            )
          : __(
              'They go live on the site right away. No email is sent, because rate change emails are off.',
              'mbc-rate-management',
            )}
      </p>
      <table className="widefat striped mbc-rates__confirm-table">
        <thead>
          <tr>
            <th scope="col">{__('Rate', 'mbc-rate-management')}</th>
            <th scope="col">{__('Now', 'mbc-rate-management')}</th>
            <th scope="col">{__('New', 'mbc-rate-management')}</th>
          </tr>
        </thead>
        <tbody>
          {changes.map((change) => (
            <tr key={change.key}>
              <th scope="row">{changeName(change)}</th>
              <td>{summaryValue(change.original, change.column.format)}</td>
              <td>
                <strong>
                  {summaryValue(change.value, change.column.format)}
                </strong>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      <div className="mbc-rates__confirm-actions">
        <Button __next40pxDefaultSize variant="tertiary" onClick={onCancel}>
          {__('Keep editing', 'mbc-rate-management')}
        </Button>
        <Button __next40pxDefaultSize variant="primary" onClick={onConfirm}>
          {sprintf(
            /* translators: %d: number of rates. */
            _n(
              'Publish %d rate',
              'Publish %d rates',
              changes.length,
              'mbc-rate-management',
            ),
            changes.length,
          )}
        </Button>
      </div>
    </Modal>
  );
}

/**
 * One product type's products and managed rates.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.type     Product type.
 * @param {Function} props.valueOf  Current value of a cell.
 * @param {Map}      props.cells    Cells.
 * @param {Object}   props.errors   Messages by cell key.
 * @param {Function} props.setValue Change a cell.
 * @param {boolean}  props.disabled Whether inputs are disabled.
 * @return {Element} Table.
 */
function RatesTable({ type, valueOf, cells, errors, setValue, disabled }) {
  const pair = findApyPair(type.columns);
  const editable = new Set(type.columns.map((column) => column.id));

  if (!type.products.length) {
    return (
      <p className="mbc-rates__empty">
        {__('No products of this type yet.', 'mbc-rate-management')}
      </p>
    );
  }

  // Visible columns the product's first row lacks, which hide it on the site.
  const missingColumns = (product) =>
    type.checked
      .filter((column) => {
        const value = editable.has(column.id)
          ? valueOf(cellKey(product.id, 0, column.id))
          : product.rows[0]?.[column.id] ?? '';
        return String(value).trim() === '';
      })
      .map((column) => column.label);

  // Rates left empty in a tier show as blanks in that tier on the site.
  const emptyInTier = (product, rowIndex) =>
    type.columns
      .filter((column) => column.visible)
      .filter(
        (column) =>
          String(valueOf(cellKey(product.id, rowIndex, column.id))).trim() ===
          '',
      )
      .map((column) => column.label);

  return (
    <div
      className="mbc-rates__scroll"
      role="region"
      tabIndex={0}
      aria-label={sprintf(
        /* translators: %s: product type name. */
        __('%s rates', 'mbc-rate-management'),
        type.name,
      )}
    >
      <table className="widefat mbc-rates__table">
        <thead>
          <tr>
            <th scope="col">{__('Product', 'mbc-rate-management')}</th>
            {type.columns.map((column) => (
              <th scope="col" key={column.id} className="mbc-rates__rate-col">
                {column.label}
                {!column.visible && (
                  <span className="mbc-rates__col-note">
                    {__('Hidden on site', 'mbc-rate-management')}
                  </span>
                )}
              </th>
            ))}
            <th scope="col" className="mbc-rates__changed-col">
              {__('Last changed', 'mbc-rate-management')}
            </th>
          </tr>
        </thead>
        {type.products.map((product) => {
          const missing = missingColumns(product);
          return (
            <tbody key={product.id} className="mbc-rates__product">
              {product.rows.map((row, rowIndex) => {
                const tierValue =
                  rowIndex && type.tier_column
                    ? String(row[type.tier_column.id] ?? '').trim()
                    : '';
                const tierEmpty = rowIndex
                  ? emptyInTier(product, rowIndex)
                  : [];
                return (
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
                            <FieldNote tone="warning">
                              {sprintf(
                                /* translators: %s: column names. */
                                __(
                                  'Fill out all rates to show on site: %s.',
                                  'mbc-rate-management',
                                ),
                                missing.join(', '),
                              )}
                            </FieldNote>
                          )}
                        </div>
                      ) : (
                        <span className="mbc-rates__tier-name">
                          {sprintf(
                            /* translators: %d: tier number. */
                            __('Tier %d', 'mbc-rate-management'),
                            rowIndex + 1,
                          )}
                          {tierValue && (
                            <span className="mbc-rates__tier-detail">
                              {type.tier_column.label}: {tierValue}
                            </span>
                          )}
                          {tierEmpty.length > 0 && (
                            <FieldNote tone="warning">
                              {sprintf(
                                /* translators: %s: column names. */
                                __(
                                  'Empty in this tier: %s',
                                  'mbc-rate-management',
                                ),
                                tierEmpty.join(', '),
                              )}
                            </FieldNote>
                          )}
                        </span>
                      )}
                    </th>
                    {type.columns.map((column) => {
                      const key = cellKey(product.id, rowIndex, column.id);
                      return (
                        <td key={column.id} data-label={column.label}>
                          <RateCell
                            cell={cells.get(key)}
                            value={valueOf(key)}
                            error={errors[key]}
                            lowApy={
                              pair &&
                              column.id === pair.apy.id &&
                              apyBelowRate(
                                valueOf(
                                  cellKey(product.id, rowIndex, pair.apy.id),
                                ),
                                valueOf(
                                  cellKey(product.id, rowIndex, pair.rate.id),
                                ),
                              )
                            }
                            setValue={setValue}
                            disabled={disabled}
                          />
                        </td>
                      );
                    })}
                    <td
                      className="mbc-rates__changed"
                      data-label={
                        rowIndex === 0
                          ? __('Last changed', 'mbc-rate-management')
                          : undefined
                      }
                    >
                      {rowIndex === 0 ? product.last_changed.label : ''}
                    </td>
                  </tr>
                );
              })}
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
 * @param {Object}   props          Props.
 * @param {Object}   props.cell     Cell.
 * @param {string}   props.value    Current value.
 * @param {string}   props.error    Error message.
 * @param {boolean}  props.lowApy   Whether APY is below the interest rate.
 * @param {Function} props.setValue Change the value.
 * @param {boolean}  props.disabled Whether the input is disabled.
 * @return {Element} Cell contents.
 */
function RateCell({ cell, value, error, lowApy, setValue, disabled }) {
  const changed = !sameValue(value, cell.original, cell.column.format);
  const { column } = cell;
  const label = [
    column.label,
    cell.productTitle,
    cell.row
      ? sprintf(
          /* translators: %d: tier number. */
          __('tier %d', 'mbc-rate-management'),
          cell.row + 1,
        )
      : '',
  ]
    .filter(Boolean)
    .join(', ');
  const noteId = `mbc-note-${cell.key.replace(/:/g, '-')}`;
  const hasNote = changed || error || lowApy;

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
        onChange={(next) => setValue(cell.key, next, column.format)}
        disabled={disabled}
        aria-invalid={error ? true : undefined}
        aria-describedby={hasNote ? noteId : undefined}
      />
      <div id={noteId}>
        {changed && (
          <FieldNote>
            {sprintf(
              /* translators: %s: previous value. */
              __('was %s', 'mbc-rate-management'),
              summaryValue(cell.original, column.format),
            )}
          </FieldNote>
        )}
        {error && <FieldNote tone="error">{error}</FieldNote>}
        {lowApy && !error && (
          <FieldNote tone="warning">
            {__('APY is usually ≥ the interest rate', 'mbc-rate-management')}
          </FieldNote>
        )}
      </div>
    </>
  );
}
