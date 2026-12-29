document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-sku-db]');
  if (!root) return;

  const endpoint = root.dataset.skuDbEndpoint || '../api/sku-db/';
  const role = root.dataset.skuRole || 'requester';
  const username = root.dataset.skuUsername || '';
  const themeStorageKey = 'jg-admin-theme';
  const themeCookieMaxAge = 60 * 60 * 24 * 365 * 2;
  const brandSessionStorageKey = 'jg-sku-db-selected-brand';

  const masterError = document.querySelector('[data-master-form-error]');
  const requestError = document.querySelector('[data-request-error]');
  const setupError = document.querySelector('[data-setup-error]');
  const applyError = document.querySelector('[data-apply-error]');
  const cogsError = document.querySelector('[data-cogs-error]');
  const salePriceError = document.querySelector('[data-sale-price-error]');
  const productNameError = document.querySelector('[data-product-name-error]');
  const astraError = document.querySelector('[data-astra-error]');
  const shippingError = document.querySelector('[data-shipping-error]');
  const inventoryError = document.querySelector('[data-inventory-error]');
  const approvalError = document.querySelector('[data-approval-error]');
  const skuPreview = document.querySelector('[data-sku-preview]');
  const skuSegmentStrip = document.querySelector('[data-sku-segment-strip]');
  const applyPreview = document.querySelector('[data-apply-preview]');
  const applyPanel = document.querySelector('[data-apply-panel]');
  const setupForm = document.querySelector('[data-setup-form]');
  const applyForm = document.querySelector('[data-apply-form]');
  const cogsModal = document.querySelector('[data-cogs-modal]');
  const cogsForm = document.querySelector('[data-cogs-form]');
  const cogsBatchList = document.querySelector('[data-cogs-batch-list]');
  const cogsBatchCount = document.querySelector('[data-cogs-batch-count]');
  const salePriceModal = document.querySelector('[data-sale-price-modal]');
  const salePriceForm = document.querySelector('[data-sale-price-form]');
  const productNameModal = document.querySelector('[data-product-name-modal]');
  const productNameForm = document.querySelector('[data-product-name-form]');
  const astraModal = document.querySelector('[data-astra-modal]');
  const astraForm = document.querySelector('[data-astra-form]');
  const shippingModal = document.querySelector('[data-shipping-modal]');
  const shippingForm = document.querySelector('[data-shipping-form]');
  const inventoryModal = document.querySelector('[data-inventory-modal]');
  const inventoryForm = document.querySelector('[data-inventory-form]');
  const inventoryAction = inventoryForm?.querySelector('[data-inventory-action]');
  const approvalModal = document.querySelector('[data-approval-modal]');
  const approvalForm = document.querySelector('[data-approval-form]');
  const approvalSummary = document.querySelector('[data-approval-summary]');
  const approvalRequester = document.querySelector('[data-approval-requester]');
  const deleteModal = document.querySelector('[data-delete-modal]');
  const deleteForm = document.querySelector('[data-delete-form]');
  const deleteSummary = document.querySelector('[data-delete-summary]');
  const deleteError = document.querySelector('[data-delete-error]');
  const branchTierModal = document.querySelector('[data-branch-tier-modal]');
  const branchTierKeyInput = document.querySelector('[data-branch-tier-key]');
  const requestList = document.querySelector('[data-request-list]');
  const tableBody = document.querySelector('[data-sku-table-body]');
  const tableWrap = tableBody?.closest('.admin-sku-table-wrap');
  const approvedLivePdfButton = document.querySelector('[data-download-approved-live-pdf]');
  const brandList = document.querySelector('[data-brand-list]');
  const unitList = document.querySelector('[data-unit-list]');
  const flavorList = document.querySelector('[data-flavor-list]');
  const productList = document.querySelector('[data-product-list]');
  const searchInput = document.querySelector('[data-sku-search]');
  const visibleCountNode = document.querySelector('[data-sku-visible-count]');
  const filterBrand = document.querySelector('[data-filter-brand]');
  const filterUnit = document.querySelector('[data-filter-unit]');
  const filterFlavor = document.querySelector('[data-filter-flavor]');
  const filterProduct = document.querySelector('[data-filter-product]');
  const brandSelects = document.querySelectorAll('[data-brand-select]');
  const skuBrandSelect = document.querySelector('[data-sku-brand-select]');
  const unitSelect = document.querySelector('[data-unit-select]');
  const flavorSelect = document.querySelector('[data-flavor-select]');
  const productSelect = document.querySelector('[data-product-select]');
  const barcodeApi = window.JGSkuBarcode;
  const barcodeModal = document.querySelector('[data-barcode-modal]');
  const barcodeModalSummary = document.querySelector('[data-barcode-modal-summary]');
  const barcodeStyleList = document.querySelector('[data-barcode-style-list]');
  const barcodeDownloadButton = document.querySelector('[data-download-selected-barcode]');

  const state = {
    database: {
      meta: { version: '1.00.00', next_quarter_start: '', next_quarter_label: '' },
      brands: [],
      units: [],
      skus: []
    },
    requests: [],
    mappingRequests: [],
    activeApprovalRequestId: null,
    pendingDelete: null,
    activeBarcodeSku: '',
    selectedBarcodeStyle: 'compact',
    page: 0
  };
  // The catalog shows ten SKUs a page, like the board ("10 of 186 SKUs", 1 / 19).
  const skuPageSize = 10;
  const pagerPrev = document.querySelector('[data-sku-page-prev]');
  const pagerNext = document.querySelector('[data-sku-page-next]');
  const pagerText = document.querySelector('[data-sku-page-text]');

  const escapeHtml = (value) => String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

  const requestJson = async (options = {}) => {
    const response = await fetch(endpoint, {
      method: options.method || 'GET',
      headers: {
        Accept: 'application/json',
        ...(options.body ? { 'Content-Type': 'application/json' } : {})
      },
      credentials: 'same-origin',
      body: options.body ? JSON.stringify(options.body) : undefined
    });

    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.ok === false) throw new Error(payload.error || `HTTP ${response.status}`);
    return payload;
  };

  const setError = (node, message) => {
    if (!node) return;
    node.hidden = !message;
    node.textContent = message || '';
  };

  const copyMessage = document.createElement('div');
  let copyMessageTimer = 0;
  let copyMessageCleanupTimer = 0;
  copyMessage.className = 'admin-sku-copy-message';
  copyMessage.setAttribute('role', 'status');
  copyMessage.setAttribute('aria-live', 'polite');
  copyMessage.hidden = true;
  root.append(copyMessage);

  const showCopyMessage = (message, isError = false, placement = 'corner') => {
    copyMessage.textContent = message;
    copyMessage.classList.remove('is-hiding');
    copyMessage.classList.toggle('is-error', isError);
    copyMessage.classList.toggle('is-center', placement === 'center');
    copyMessage.hidden = false;
    window.clearTimeout(copyMessageTimer);
    window.clearTimeout(copyMessageCleanupTimer);
    copyMessageTimer = window.setTimeout(() => {
      copyMessage.classList.add('is-hiding');
      copyMessageCleanupTimer = window.setTimeout(() => {
        copyMessage.hidden = true;
        copyMessage.classList.remove('is-center', 'is-hiding');
      }, 360);
    }, 1700);
  };

  const pdfByteLength = (value) => new Blob([value]).size;

  const normalizePdfText = (value) => String(value ?? '')
    .normalize('NFKD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^\x20-\x7E]/g, '?');

  const escapePdfString = (value) => normalizePdfText(value)
    .replace(/\\/g, '\\\\')
    .replace(/\(/g, '\\(')
    .replace(/\)/g, '\\)');

  const truncatePdfText = (value, maxCharacters) => {
    const normalized = normalizePdfText(value).replace(/\s+/g, ' ').trim();
    if (normalized.length <= maxCharacters) return normalized;
    return `${normalized.slice(0, Math.max(0, maxCharacters - 3))}...`;
  };

  const buildPdfDocument = (pageContents) => {
    const pageCount = pageContents.length;
    const fontObjectNumber = 3 + (pageCount * 2);
    const objects = [
      '<< /Type /Catalog /Pages 2 0 R >>',
      `<< /Type /Pages /Kids [${pageContents.map((_, index) => `${3 + (index * 2)} 0 R`).join(' ')}] /Count ${pageCount} >>`
    ];

    pageContents.forEach((content, index) => {
      const pageObjectNumber = 3 + (index * 2);
      const contentObjectNumber = pageObjectNumber + 1;
      objects.push(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 ${fontObjectNumber} 0 R >> >> /Contents ${contentObjectNumber} 0 R >>`);
      objects.push(`<< /Length ${pdfByteLength(content)} >>\nstream\n${content}\nendstream`);
    });

    objects.push('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>');

    let pdf = '%PDF-1.4\n';
    const offsets = [0];
    objects.forEach((body, index) => {
      offsets[index + 1] = pdfByteLength(pdf);
      pdf += `${index + 1} 0 obj\n${body}\nendobj\n`;
    });

    const xrefOffset = pdfByteLength(pdf);
    pdf += `xref\n0 ${objects.length + 1}\n`;
    pdf += '0000000000 65535 f \n';
    offsets.slice(1).forEach((offset) => {
      pdf += `${String(offset).padStart(10, '0')} 00000 n \n`;
    });
    pdf += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xrefOffset}\n%%EOF`;

    return new Blob([pdf], { type: 'application/pdf' });
  };

  const buildApprovedLivePdf = (rows) => {
    const pageWidth = 842;
    const pageHeight = 595;
    const margin = 32;
    const rowHeight = 18;
    const rowsPerPage = 24;
    const generatedAt = new Date().toLocaleString('en-US', {
      year: 'numeric',
      month: 'short',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit'
    });
    const columns = [
      { label: 'SKU', width: 75, value: (row) => row.sku, chars: 14 },
      { label: 'TAG', width: 100, value: (row) => row.tag, chars: 21 },
      { label: 'Product Name', width: 110, value: (row) => row.product_name, chars: 24 },
      { label: 'Brand', width: 80, value: (row) => row.brand_name, chars: 17 },
      { label: 'Flavor', width: 70, value: (row) => row.flavor_name, chars: 15 },
      { label: 'Unit', width: 50, value: (row) => row.unit_name, chars: 10 },
      { label: 'Vol', width: 35, value: (row) => row.volume, chars: 7 },
      { label: 'ASTRA', width: 40, value: (row) => row.astra ?? '', chars: 8 },
      { label: 'Stock', width: 40, value: (row) => row.current_stock ?? row.starting_stock ?? 0, chars: 8 },
      { label: 'Trigger', width: 40, value: (row) => row.stock_trigger ?? 0, chars: 8 },
      { label: 'COGS', width: 60, value: (row) => row.cogs ?? 0, chars: 11 },
      { label: 'Sale', width: 65, value: (row) => row.sale_price ?? 0, chars: 12 }
    ];
    const tableWidth = columns.reduce((total, column) => total + column.width, 0);

    const drawText = (commands, text, x, y, size = 7) => {
      commands.push(`0 0 0 rg BT /F1 ${size} Tf ${x.toFixed(2)} ${y.toFixed(2)} Td (${escapePdfString(text)}) Tj ET`);
    };

    const drawMutedText = (commands, text, x, y, size = 7) => {
      commands.push(`0.35 0.35 0.35 rg BT /F1 ${size} Tf ${x.toFixed(2)} ${y.toFixed(2)} Td (${escapePdfString(text)}) Tj ET`);
    };

    const drawRule = (commands, x1, y, x2) => {
      commands.push(`0.80 0.80 0.80 RG 0.5 w ${x1.toFixed(2)} ${y.toFixed(2)} m ${x2.toFixed(2)} ${y.toFixed(2)} l S`);
    };

    const drawHeader = (commands, pageNumber, pageTotal) => {
      drawText(commands, 'Approved Live SKU Database', margin, pageHeight - 38, 16);
      drawMutedText(commands, `Generated ${generatedAt} | Version ${state.database.meta?.version || '1.00.00'} | ${rows.length} approved live SKUs`, margin, pageHeight - 56, 8);
      drawMutedText(commands, `Page ${pageNumber} of ${pageTotal}`, pageWidth - margin - 72, pageHeight - 56, 8);
      drawRule(commands, margin, pageHeight - 72, pageWidth - margin);
    };

    const drawTableHeader = (commands, y) => {
      commands.push(`0.92 0.94 0.90 rg ${margin.toFixed(2)} ${(y - 5).toFixed(2)} ${tableWidth.toFixed(2)} 17 re f`);
      let x = margin;
      columns.forEach((column) => {
        drawText(commands, column.label, x + 3, y, 7);
        x += column.width;
      });
      drawRule(commands, margin, y - 8, margin + tableWidth);
    };

    const drawRow = (commands, row, y, index) => {
      if (index % 2 === 1) {
        commands.push(`0.98 0.98 0.96 rg ${margin.toFixed(2)} ${(y - 5).toFixed(2)} ${tableWidth.toFixed(2)} 16 re f`);
      }

      let x = margin;
      columns.forEach((column) => {
        drawText(commands, truncatePdfText(column.value(row), column.chars), x + 3, y, 7);
        x += column.width;
      });
      drawRule(commands, margin, y - 8, margin + tableWidth);
    };

    const sortedRows = rows.slice().sort((a, b) => String(a.sku || '').localeCompare(String(b.sku || '')));
    const pageTotal = Math.max(1, Math.ceil(sortedRows.length / rowsPerPage));
    const pageContents = [];

    for (let pageIndex = 0; pageIndex < pageTotal; pageIndex += 1) {
      const commands = [];
      const pageRows = sortedRows.slice(pageIndex * rowsPerPage, (pageIndex + 1) * rowsPerPage);
      drawHeader(commands, pageIndex + 1, pageTotal);
      drawTableHeader(commands, pageHeight - 102);

      if (!pageRows.length) {
        drawMutedText(commands, 'No approved live SKUs are currently available.', margin, pageHeight - 132, 9);
      } else {
        pageRows.forEach((row, rowIndex) => {
          drawRow(commands, row, pageHeight - 125 - (rowIndex * rowHeight), rowIndex);
        });
      }

      pageContents.push(commands.join('\n'));
    }

    return buildPdfDocument(pageContents);
  };

  const downloadApprovedLivePdf = () => {
    const rows = state.database.skus || [];
    if (!rows.length) {
      showCopyMessage('No approved live SKUs to download.', true, 'center');
      return;
    }

    try {
      const blob = buildApprovedLivePdf(rows);
      const date = new Date().toISOString().slice(0, 10);
      const url = window.URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = `jenang-gemi-approved-live-skus-${date}.pdf`;
      link.style.display = 'none';
      root.append(link);
      link.click();
      link.remove();
      window.setTimeout(() => window.URL.revokeObjectURL(url), 1000);
      showCopyMessage('Approved Live PDF downloaded.', false, 'center');
    } catch (_error) {
      showCopyMessage('Unable to create Approved Live PDF.', true, 'center');
    }
  };

  const copyTextToClipboard = async (text) => {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(text);
      return;
    }

    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.top = '-999px';
    textarea.style.left = '-999px';
    document.body.append(textarea);
    textarea.select();
    textarea.setSelectionRange(0, textarea.value.length);
    const copied = document.execCommand('copy');
    textarea.remove();

    if (!copied) {
      throw new Error('Clipboard copy failed.');
    }
  };

  const downloadBarcode = (sku, style = 'standard') => {
    if (!barcodeApi || typeof barcodeApi.buildSvg !== 'function') {
      throw new Error('Barcode generator is unavailable. Refresh the page and try again.');
    }

    const barcode = barcodeApi.buildSvg(sku, { style });
    const blob = new Blob([barcode.svg], { type: 'image/svg+xml;charset=utf-8' });
    const url = window.URL.createObjectURL(blob);
    const link = document.createElement('a');
    const row = state.database.skus.find((item) => String(item.sku || '') === barcode.sku);
    link.href = url;
    link.download = typeof barcodeApi.buildFilename === 'function'
      ? barcodeApi.buildFilename(row || { sku: barcode.sku })
      : `${barcode.sku}_BARCODE.SVG`;
    link.style.display = 'none';
    root.append(link);
    link.click();
    link.remove();
    window.setTimeout(() => window.URL.revokeObjectURL(url), 1000);
    return barcode.ean13;
  };

  const barcodePreview = document.querySelector('[data-barcode-preview]');
  const barcodeModalTitle = document.querySelector('[data-barcode-modal-title]');

  const renderBarcodePreview = () => {
    if (!barcodePreview || !state.activeBarcodeSku || !barcodeApi) return;
    const style = (barcodeApi.styles || []).find((item) => item.id === state.selectedBarcodeStyle) || barcodeApi.styles?.[0];
    const barcode = barcodeApi.buildSvg(state.activeBarcodeSku, { style: style?.id || 'standard' });
    const previewUrl = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(barcode.svg)}`;
    barcodePreview.dataset.ratio = style?.ratio || '';
    barcodePreview.innerHTML = `<img src="${previewUrl}" alt="${escapeHtml(style?.label || 'Standard')} EAN-13 barcode preview, ${escapeHtml(style?.ratio || '')}" title="${escapeHtml(style?.description || '')}">`;
  };

  const selectBarcodeStyle = (styleId) => {
    const styles = Array.isArray(barcodeApi?.styles) ? barcodeApi.styles : [];
    const nextStyle = styles.some((style) => style.id === styleId) ? styleId : (styles[0]?.id || 'standard');
    state.selectedBarcodeStyle = nextStyle;
    barcodeStyleList?.querySelectorAll('[data-barcode-style]').forEach((button) => {
      const selected = button.dataset.barcodeStyle === nextStyle;
      button.classList.toggle('is-selected', selected);
      button.setAttribute('aria-checked', selected ? 'true' : 'false');
      button.tabIndex = selected ? 0 : -1;
    });
    renderBarcodePreview();
  };

  const renderBarcodeStylePicker = () => {
    if (!barcodeStyleList || !state.activeBarcodeSku || !barcodeApi) return;
    const styles = Array.isArray(barcodeApi.styles) ? barcodeApi.styles : [];
    barcodeStyleList.innerHTML = styles.map((style) => `
        <button type="button" role="radio" class="admin-barcode-style-card" data-barcode-style="${escapeHtml(style.id)}" aria-checked="false" title="${escapeHtml(style.label)}: ${escapeHtml(style.description)}">${escapeHtml(style.ratio)}</button>
      `).join('');
    selectBarcodeStyle(state.selectedBarcodeStyle);
  };

  const openBarcodeModal = (sku) => {
    if (!barcodeModal || !barcodeApi) {
      throw new Error('Barcode style picker is unavailable. Refresh the page and try again.');
    }
    const barcode = barcodeApi.buildSvg(sku);
    state.activeBarcodeSku = barcode.sku;
    const row = state.database.skus.find((item) => String(item.sku || '') === barcode.sku);
    if (barcodeModalTitle) barcodeModalTitle.textContent = `Barcode · ${row?.tag || barcode.sku}`;
    if (barcodeModalSummary) {
      const ean = String(barcode.ean13 || '');
      barcodeModalSummary.textContent = `EAN-13 · ${ean.slice(0, 1)} ${ean.slice(1, 7)} ${ean.slice(7)}`;
    }
    renderBarcodeStylePicker();
    barcodeModal.hidden = false;
    window.requestAnimationFrame(() => barcodeStyleList?.querySelector('[aria-checked="true"]')?.focus());
  };

  const closeBarcodeModal = () => {
    if (!barcodeModal) return;
    barcodeModal.hidden = true;
    state.activeBarcodeSku = '';
  };

  const clearSkuRowMenuSpace = () => {
    if (tableWrap instanceof HTMLElement) {
      tableWrap.style.removeProperty('--sku-row-menu-space');
    }
  };

  const reserveSkuRowMenuSpace = (panel) => {
    if (!(tableWrap instanceof HTMLElement) || !(panel instanceof HTMLElement)) return;

    clearSkuRowMenuSpace();
    const overflow = Math.ceil(panel.getBoundingClientRect().bottom - tableWrap.getBoundingClientRect().bottom);
    if (overflow > 0) {
      tableWrap.style.setProperty('--sku-row-menu-space', `${overflow + 8}px`);
    }
  };

  const closeSkuRowMenus = () => {
    document.querySelectorAll('[data-sku-row-menu]').forEach((menu) => {
      const trigger = menu.querySelector('[data-sku-row-menu-trigger]');
      const panel = menu.querySelector('[data-sku-row-menu-panel]');
      if (trigger instanceof HTMLButtonElement) {
        trigger.setAttribute('aria-expanded', 'false');
      }
      if (panel instanceof HTMLElement) {
        panel.hidden = true;
      }
    });
    clearSkuRowMenuSpace();
  };

  const closeMasterRemoveTokens = (exceptToken = null) => {
    document.querySelectorAll('[data-master-token].is-remove-open').forEach((token) => {
      if (exceptToken && token === exceptToken) return;
      token.classList.remove('is-remove-open');
      token.setAttribute('aria-expanded', 'false');
    });
  };

  const setRequired = (field, required) => {
    if (field && 'required' in field) field.required = required;
  };

  const volumeKey = (value) => {
    const number = Number(value);
    return Number.isFinite(number) ? number.toFixed(1) : String(value || '').trim();
  };

  const productFamilyLabel = (row) => String(row?.base_product_name || row?.product_name || 'Product').trim();

  const cogsGroupLabel = (row) => {
    const family = productFamilyLabel(row);
    const size = `${row?.volume || ''}${row?.unit_name ? ` ${row.unit_name}` : ''}`.trim();
    return [family, size].filter(Boolean).join(' ');
  };

  const selectedCogsBatchSkus = () => {
    if (!cogsBatchList) return [];
    return Array.from(cogsBatchList.querySelectorAll('[data-cogs-batch-sku]:checked'))
      .map((input) => input instanceof HTMLInputElement ? String(input.value || '') : '')
      .filter(Boolean);
  };

  const formatCogsMoney = (value) => {
    const amount = Number(value);
    return `Rp ${Number.isFinite(amount) ? Math.round(amount).toLocaleString('id-ID') : '0'}`;
  };

  const formatRupiahInput = (value) => {
    const amount = Number(value);
    return Number.isFinite(amount)
      ? amount.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 })
      : '0';
  };

  // Request dates read like the board ("1 Dec"), in the dashboard's regional setting.
  const requestDate = (value) => {
    const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) return String(value || '');
    let locale = 'id-ID';
    try {
      const regional = JSON.parse(window.localStorage.getItem('jg-admin-regional-defaults') || '{}') || {};
      locale = regional.dateFormat === 'mdy' ? 'en-US' : regional.dateFormat === 'iso' ? 'en-CA' : (regional.numberLocale && regional.numberLocale !== 'id-ID' ? 'en-GB' : 'id-ID');
    } catch (_error) { locale = 'id-ID'; }
    const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
    const sameYear = Number(match[1]) === new Date().getFullYear();
    return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: sameYear ? undefined : 'numeric', timeZone: 'UTC' }).format(date);
  };

  // Create SKU money fields read like the board (36.500); saving sends the plain number.
  const parseRupiahField = (value) => {
    const raw = String(value ?? '').trim().replace(/^rp\s*/i, '').replace(/\s+/g, '');
    if (!raw) return '';
    const normalized = /^\d{1,3}(\.\d{3})+(,\d{1,2})?$/.test(raw) || raw.includes(',') ? raw.replace(/\./g, '').replace(',', '.') : raw;
    const amount = Number(normalized);
    return Number.isFinite(amount) && amount >= 0 ? amount.toFixed(2) : null;
  };

  const cogsMultiplier = (row) => {
    const volume = Number(row?.volume || 0);
    const astra = Number(row?.astra || volume);
    return volume > 0 && astra > 0 ? Math.max(1, volume / astra) : 1;
  };

  const cogsLinkKey = (row) => [
    row?.brand_id || '',
    row?.unit_id || '',
    row?.product_id || '',
    row?.flavor_id || '',
    Number(row?.astra || row?.volume || 0).toFixed(2)
  ].join('|');

  const plannedCogsChanges = (sellingUnitCogs) => {
    const plan = new Map();
    selectedCogsBatchSkus().forEach((selectedSku) => {
      const selectedRow = state.database.skus.find((row) => String(row.sku || '') === selectedSku);
      if (!selectedRow) return;
      const baseCogs = sellingUnitCogs / cogsMultiplier(selectedRow);
      const linkKey = cogsLinkKey(selectedRow);
      state.database.skus.forEach((row) => {
        if (cogsLinkKey(row) !== linkKey) return;
        plan.set(String(row.sku || ''), Math.round(baseCogs * cogsMultiplier(row) * 100) / 100);
      });
    });
    return plan;
  };

  const updateCogsReview = () => {
    if (!(cogsForm instanceof HTMLFormElement)) return;
    const mode = String(new window.FormData(cogsForm).get('change_mode') || 'quarterly');
    const selected = selectedCogsBatchSkus().length;
    const currentPrice = Number(cogsForm.elements.old_price?.value || 0);
    const newPriceRaw = String(cogsForm.elements.new_price?.value || '').trim();
    const newPrice = Number(newPriceRaw);
    const hasValidPrice = newPriceRaw !== '' && Number.isFinite(newPrice) && newPrice >= 0;
    const delta = hasValidPrice ? newPrice - currentPrice : 0;
    const sourceSku = String(cogsForm.elements.sku?.value || '');
    const sourceRow = state.database.skus.find((row) => String(row.sku || '') === sourceSku);
    const sourceMultiplier = cogsMultiplier(sourceRow);
    const baseCogs = hasValidPrice ? newPrice / sourceMultiplier : 0;
    const plannedChanges = hasValidPrice ? plannedCogsChanges(newPrice) : new Map();
    const affected = plannedChanges.size;
    const linked = Math.max(0, affected - selected);
    const nextQuarterLabel = String(state.database.meta?.next_quarter_label || 'Next quarter');
    const nextQuarterStart = String(state.database.meta?.next_quarter_start || '').slice(0, 10);
    const retroConfirmWrap = cogsForm.querySelector('[data-cogs-retro-confirm-wrap]');
    const retroConfirm = cogsForm.querySelector('[data-cogs-retro-confirm]');
    const submit = cogsForm.querySelector('[data-cogs-submit]');

    const setText = (selector, value) => {
      const node = cogsForm.querySelector(selector);
      if (node) node.textContent = value;
    };
    setText('[data-cogs-current-price]', formatCogsMoney(currentPrice));
    setText('[data-cogs-review-price]', hasValidPrice ? formatCogsMoney(newPrice) : 'Enter a cost');
    setText('[data-cogs-review-base]', hasValidPrice ? formatCogsMoney(baseCogs) : '—');
    setText('[data-cogs-review-selection]', `${affected || selected} affected${linked ? ` · ${linked} linked` : ''}`);
    setText('[data-cogs-review-mode]', mode === 'retroactive' ? 'Master hard set' : nextQuarterLabel);
    setText('[data-cogs-review-effective]', mode === 'retroactive'
      ? 'All historical periods'
      : (nextQuarterStart ? `${nextQuarterLabel} · ${nextQuarterStart}` : nextQuarterLabel));

    const deltaNode = cogsForm.querySelector('[data-cogs-delta]');
    if (deltaNode) {
      deltaNode.textContent = !hasValidPrice || Math.abs(delta) < 0.005
        ? 'No price change'
        : `${delta > 0 ? '+' : '−'}${formatCogsMoney(Math.abs(delta))} per unit`;
      deltaNode.classList.toggle('is-up', delta > 0.005);
      deltaNode.classList.toggle('is-down', delta < -0.005);
    }

    const impact = cogsForm.querySelector('[data-cogs-impact]');
    if (impact) {
      impact.textContent = mode === 'retroactive'
        ? `This will replace historical COGS for ${affected || 'no'} SKU${affected === 1 ? '' : 's'}, including ASTRA-linked sizes, and supersede earlier schedules.`
        : `The current quarter stays unchanged. ${affected || 'No'} SKU${affected === 1 ? '' : 's'} will update in ${nextQuarterLabel}; linked sizes use Volume ÷ ASTRA.`;
      impact.classList.toggle('is-danger', mode === 'retroactive');
    }

    if (retroConfirmWrap instanceof HTMLElement) retroConfirmWrap.hidden = mode !== 'retroactive';
    const retroConfirmed = mode !== 'retroactive' || (retroConfirm instanceof HTMLInputElement && retroConfirm.checked);
    if (submit instanceof HTMLButtonElement) {
      submit.textContent = mode === 'retroactive'
        ? `Hard set ${affected || 0} SKU${affected === 1 ? '' : 's'}`
        : `Schedule ${affected || 0} SKU${affected === 1 ? '' : 's'} for ${nextQuarterLabel}`;
      submit.classList.toggle('admin-danger-btn', mode === 'retroactive');
      submit.classList.toggle('admin-primary-btn', mode !== 'retroactive');
      submit.disabled = selected < 1 || affected < 1 || !hasValidPrice || !retroConfirmed;
    }
  };

  const updateCogsBatchCount = () => {
    if (!cogsBatchCount) return;
    const selected = selectedCogsBatchSkus().length;
    const total = cogsBatchList?.querySelectorAll('[data-cogs-batch-sku]').length || 0;
    const groupLabel = cogsBatchList?.dataset.cogsBatchGroupLabel || '';
    cogsBatchCount.textContent = `${selected} of ${total} selected${groupLabel ? ` · ${groupLabel}` : ''}`;
    updateCogsReview();
  };

  const syncCogsFields = () => {
    if (!(cogsForm instanceof HTMLFormElement)) return;
    const nextQuarterLabel = String(state.database.meta?.next_quarter_label || 'the next quarter');
    const nextQuarterStart = String(state.database.meta?.next_quarter_start || '').slice(0, 10);
    const quarterCopy = cogsForm.querySelector('[data-cogs-quarter-copy]');
    if (quarterCopy) {
      quarterCopy.textContent = nextQuarterStart
        ? `${nextQuarterLabel} · starts ${nextQuarterStart}`
        : 'Starts at the next calendar-quarter boundary.';
    }
    updateCogsReview();
  };

  const syncInventoryFields = () => {
    if (!(inventoryForm instanceof HTMLFormElement)) return;
    const mode = String(inventoryAction?.value || 'set_total');
    const newStockWrap = inventoryForm.querySelector('[name="new_stock"]')?.closest('label');
    const addWrap = inventoryForm.querySelector('[data-inventory-add-wrap]');
    const subtractWrap = inventoryForm.querySelector('[data-inventory-subtract-wrap]');
    const poWrap = inventoryForm.querySelector('[data-inventory-po-wrap]');
    const newStock = inventoryForm.elements.new_stock;
    const quantityToAdd = inventoryForm.elements.quantity_to_add;
    const quantityToSubtract = inventoryForm.elements.quantity_to_subtract;
    const poNumber = inventoryForm.elements.po_number;

    if (newStockWrap instanceof HTMLElement) newStockWrap.hidden = mode !== 'set_total';
    if (addWrap instanceof HTMLElement) addWrap.hidden = mode !== 'add_stock';
    if (subtractWrap instanceof HTMLElement) subtractWrap.hidden = mode !== 'subtract_stock';
    if (poWrap instanceof HTMLElement) poWrap.hidden = mode !== 'add_stock';

    setRequired(newStock, mode === 'set_total');
    setRequired(quantityToAdd, mode === 'add_stock');
    setRequired(quantityToSubtract, mode === 'subtract_stock');
    setRequired(poNumber, mode === 'add_stock');

    if (mode !== 'add_stock') {
      quantityToAdd.value = '';
      poNumber.value = '';
    }
    if (mode !== 'subtract_stock') quantityToSubtract.value = '';
    if (mode !== 'set_total') {
      newStock.value = '';
    }
    inventoryForm.querySelectorAll('[data-inventory-mode]').forEach((button) => {
      const selected = button.dataset.inventoryMode === mode;
      button.setAttribute('aria-checked', selected ? 'true' : 'false');
      button.tabIndex = selected ? 0 : -1;
    });
    updateInventoryAfter();
  };

  // "After saving" line under the inventory change: the base stock the change leaves behind.
  const updateInventoryAfter = () => {
    if (!(inventoryForm instanceof HTMLFormElement)) return;
    const node = inventoryForm.querySelector('[data-inventory-after]');
    if (!node) return;
    const mode = String(inventoryAction?.value || 'set_total');
    const base = Number(inventoryForm.elements.base_stock_display?.value || 0);
    const raw = mode === 'set_total' ? inventoryForm.elements.new_stock?.value
      : mode === 'add_stock' ? inventoryForm.elements.quantity_to_add?.value
        : inventoryForm.elements.quantity_to_subtract?.value;
    const amount = Number(raw);
    if (String(raw ?? '').trim() === '' || !Number.isFinite(amount)) {
      node.textContent = `${base.toLocaleString('id-ID')} units`;
      node.classList.remove('is-bad');
      return;
    }
    const after = mode === 'set_total' ? amount : mode === 'add_stock' ? base + amount : base - amount;
    node.textContent = `${Math.round(after).toLocaleString('id-ID')} units`;
    node.classList.toggle('is-bad', after < 0);
  };

  const normalizeTheme = (theme) => {
    if (theme === 'minimal-white' || theme === 'classic-white' || theme === 'light') return 'light';
    if (theme === 'minimal-black' || theme === 'prism' || theme === 'dark') return 'dark';
    return 'dark';
  };

  const readThemeCookie = () => {
    const escapedKey = themeStorageKey.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const match = document.cookie.match(new RegExp(`(?:^|; )${escapedKey}=([^;]*)`));
    return match ? decodeURIComponent(match[1]) : '';
  };

  const writeThemeCookie = (theme) => {
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${themeStorageKey}=${encodeURIComponent(theme)}; Path=/; SameSite=Lax; Max-Age=${themeCookieMaxAge}${secure}`;
  };

  const readStoredTheme = () => {
    try {
      return window.localStorage.getItem(themeStorageKey) || readThemeCookie();
    } catch (_error) {
      return readThemeCookie();
    }
  };

  const writeStoredTheme = (theme) => {
    try {
      window.localStorage.setItem(themeStorageKey, theme);
    } catch (_error) {
      // Cookies keep the device preference when localStorage is unavailable.
    }
    writeThemeCookie(theme);
  };

  const applyTheme = (theme) => {
    const normalizedTheme = normalizeTheme(theme);
    document.documentElement.dataset.adminTheme = normalizedTheme;
    writeStoredTheme(normalizedTheme);
  };

  const buildOptions = (items, placeholder) => [
    `<option value="">${escapeHtml(placeholder)}</option>`,
    ...items.map((item) => `<option value="${escapeHtml(item.id || '')}">${escapeHtml(item.code || '--')} · ${escapeHtml(item.name || '')}</option>`)
  ].join('');

  const buildEntityFilterOptions = (items, placeholder) => [
    `<option value="">${escapeHtml(placeholder)}</option>`,
    ...items
      .filter((item) => item?.id && item?.name)
      .slice()
      .sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')))
      .map((item) => `<option value="${escapeHtml(item.id || '')}">${escapeHtml(item.name || '')}</option>`)
  ].join('');

  const setSelectValue = (select, value, isValid) => {
    if (!select) return '';
    const normalizedValue = isValid ? value : '';
    select.value = normalizedValue;
    return normalizedValue;
  };

  const findBrand = (brandId) => state.database.brands.find((brand) => brand.id === brandId) || null;

  const allBrandSelects = () => [...brandSelects, ...(skuBrandSelect ? [skuBrandSelect] : [])];

  const getStoredBrandId = () => {
    try {
      return window.sessionStorage.getItem(brandSessionStorageKey) || '';
    } catch (_error) {
      return '';
    }
  };

  const storeBrandId = (brandId) => {
    try {
      if (brandId) {
        window.sessionStorage.setItem(brandSessionStorageKey, brandId);
      } else {
        window.sessionStorage.removeItem(brandSessionStorageKey);
      }
    } catch (_error) {
      // Ignore sessionStorage failures and keep the page usable.
    }
  };

  const resolveSelectedBrandId = () => {
    const storedBrandId = getStoredBrandId();
    if (storedBrandId && state.database.brands.some((brand) => brand.id === storedBrandId)) {
      return storedBrandId;
    }

    const liveBrandId = allBrandSelects()
      .map((select) => String(select.value || ''))
      .find((brandId) => brandId && state.database.brands.some((brand) => brand.id === brandId));

    return liveBrandId || '';
  };

  const applySharedBrandSelection = (brandId) => {
    const normalizedBrandId = brandId && state.database.brands.some((brand) => brand.id === brandId) ? brandId : '';

    brandSelects.forEach((select) => {
      select.value = normalizedBrandId;
    });

    if (skuBrandSelect) {
      skuBrandSelect.value = normalizedBrandId || (state.database.brands[0]?.id || '');
    }

    storeBrandId(normalizedBrandId);
  };

  const activePrimaryForm = () => setupForm;

  const getPrimarySelections = () => {
    const form = activePrimaryForm();
    if (!(form instanceof HTMLFormElement)) return null;
    return {
      brand_id: String(form.elements.brand_id?.value || ''),
      unit_id: String(form.elements.unit_id?.value || ''),
      volume: String(form.elements.volume?.value || '').trim(),
      astra: String(form.elements.astra?.value || '').trim(),
      flavor_id: String(form.elements.flavor_id?.value || ''),
      product_id: String(form.elements.product_id?.value || '')
    };
  };

  const refreshBrandSelects = () => {
    const brands = state.database.brands || [];
    const selectedBrandId = resolveSelectedBrandId();

    brandSelects.forEach((select) => {
      select.innerHTML = buildOptions(brands, 'Select brand');
    });

    if (skuBrandSelect) {
      skuBrandSelect.innerHTML = buildOptions(brands, 'Select brand');
    }

    applySharedBrandSelection(selectedBrandId);
  };

  const refreshUnitSelect = () => {
    if (!unitSelect) return;
    const current = unitSelect.value;
    const units = state.database.units || [];
    unitSelect.innerHTML = buildOptions(units, 'Select unit');
    unitSelect.value = current && units.some((unit) => unit.id === current) ? current : (units[0]?.id || '');
  };

  const refreshBrandBoundSelects = () => {
    const brand = findBrand(skuBrandSelect?.value || '');
    const flavors = brand?.flavors || [];
    const products = brand?.products || [];

    if (flavorSelect) {
      const current = flavorSelect.value;
      flavorSelect.innerHTML = buildOptions(flavors, 'Select flavor');
      flavorSelect.value = current && flavors.some((item) => item.id === current) ? current : (flavors[0]?.id || '');
    }

    if (productSelect) {
      const current = productSelect.value;
      productSelect.innerHTML = buildOptions(products, 'Select product');
      productSelect.value = current && products.some((item) => item.id === current) ? current : (products[0]?.id || '');
    }
  };

  const computeSkuPreview = () => {
    const values = getPrimarySelections();
    if (!values) return '------------';

    const brand = findBrand(values.brand_id);
    const unit = state.database.units.find((item) => item.id === values.unit_id);
    const flavor = brand?.flavors?.find((item) => item.id === values.flavor_id);
    const product = brand?.products?.find((item) => item.id === values.product_id);
    const volumeDigits = /^\d{1,3}(\.\d)?$/.test(values.volume)
      ? String(Math.round(Number(values.volume) * 10)).padStart(4, '0')
      : '----';

    return `${brand?.code || '--'}${unit?.code || '--'}${volumeDigits}${flavor?.code || '--'}${product?.code || '--'}`;
  };

  const isPrimarySelectionComplete = () => {
    const values = getPrimarySelections();
    if (!values || !/^\d{1,3}(\.\d)?$/.test(values.volume)) return false;

    const brand = findBrand(values.brand_id);
    const unit = state.database.units.find((item) => item.id === values.unit_id);
    const flavor = brand?.flavors?.find((item) => item.id === values.flavor_id);
    const product = brand?.products?.find((item) => item.id === values.product_id);

    return !!(brand && unit && flavor && product);
  };

  const getPreviewSegments = () => {
    const values = getPrimarySelections();
    const brand = values ? findBrand(values.brand_id) : null;
    const unit = values ? state.database.units.find((item) => item.id === values.unit_id) : null;
    const flavor = values ? brand?.flavors?.find((item) => item.id === values.flavor_id) : null;
    const product = values ? brand?.products?.find((item) => item.id === values.product_id) : null;
    const volumeDigits = values && /^\d{1,3}(\.\d)?$/.test(values.volume)
      ? String(Math.round(Number(values.volume) * 10)).padStart(4, '0')
      : '----';

    return [
      { label: 'BR', value: brand?.code || '--', name: brand?.name || 'Brand' },
      { label: 'UN', value: unit?.code || '--', name: unit?.name || 'Unit' },
      { label: 'VOL', value: volumeDigits, name: values?.volume || 'Volume' },
      { label: 'FL', value: flavor?.code || '--', name: flavor?.name || 'Flavor' },
      { label: 'PR', value: product?.code || '--', name: product?.name || 'Product' }
    ];
  };

  const renderPreviewSegments = () => {
    if (!skuSegmentStrip) return;
    skuSegmentStrip.innerHTML = getPreviewSegments().map((segment) => `
      <span>
        <b>${escapeHtml(segment.label)}</b>
        <em>${escapeHtml(segment.value)}</em>
        <small>${escapeHtml(segment.name)}</small>
      </span>
    `).join('');
  };

  const renderPreview = () => {
    const preview = computeSkuPreview();
    if (skuPreview) skuPreview.textContent = preview;
    if (applyPreview) applyPreview.textContent = preview;
    renderPreviewSegments();
    renderCreateSummary(preview);
  };

  // Create SKU view: the barcode, tag, name and margin of the SKU being built.
  const createBarcode = document.querySelector('[data-sku-create-barcode]');
  let createBarcodeSku = '';
  const renderCreateSummary = (preview = computeSkuPreview()) => {
    if (!createBarcode || !(setupForm instanceof HTMLFormElement)) return;
    const complete = /^\d{12}$/.test(preview);
    if (complete && barcodeApi && createBarcodeSku !== preview) {
      try {
        const barcode = barcodeApi.buildSvg(preview, { style: 'compact' });
        // The board draws the bars alone over the SKU number, 64px tall, each bar growing in turn.
        // The preview draws the real EAN-13 modules one pixel wide (the download keeps its digits).
        const modules = String(barcode.modules || '');
        const runs = [];
        for (let index = 0; index < modules.length;) {
          let next = index;
          while (next < modules.length && modules[next] === modules[index]) next += 1;
          runs.push([modules[index], next - index]);
          index = next;
        }
        let barIndex = 0;
        createBarcode.innerHTML = `<span class="pp-barcode-bars">${runs.map(([module, length], index) => {
          if (module !== '1') return '';
          const gap = runs[index + 1]?.[0] === '0' ? runs[index + 1][1] : 0;
          const delay = (barIndex++ * 0.01).toFixed(2);
          return `<span style="width:${length}px;margin-right:${gap}px;animation-delay:${delay}s"></span>`;
        }).join('')}</span>`;
        createBarcodeSku = preview;
      } catch (_error) {
        createBarcode.innerHTML = '';
        createBarcodeSku = '';
      }
    } else if (!complete && createBarcodeSku) {
      createBarcode.innerHTML = '';
      createBarcodeSku = '';
    }
    createBarcode.closest('.pp-barcode')?.classList.toggle('is-empty', !complete);
    const values = getPrimarySelections();
    const brand = findBrand(values?.brand_id || '');
    const unit = state.database.units.find((item) => item.id === values?.unit_id);
    const flavor = brand?.flavors?.find((item) => item.id === values?.flavor_id);
    const product = brand?.products?.find((item) => item.id === values?.product_id);
    const tag = String(setupForm.elements.tag?.value || '').trim().toUpperCase().replace(/\s+/g, '_');
    setText('[data-sku-create-tag]', tag || '—');
    const name = [brand?.name, product?.name, flavor?.name, values?.volume ? `${values.volume}${unit?.name ? ` ${unit.name}` : ''}` : ''].filter(Boolean).join(' ');
    setText('[data-sku-create-name]', name || '—');
    const marginNode = document.querySelector('[data-sku-create-margin]');
    if (marginNode && applyForm instanceof HTMLFormElement) {
      const cogs = Number(parseRupiahField(applyForm.elements.cogs?.value) || 0);
      const sale = Number(parseRupiahField(applyForm.elements.sale_price?.value) || 0);
      const margin = sale > 0 ? ((sale - cogs) / sale) * 100 : null;
      marginNode.textContent = margin === null ? 'Add a sale price' : `${margin.toLocaleString('en-US', { maximumFractionDigits: 0 })}% at Rp ${Math.round(sale).toLocaleString('id-ID')}`;
      marginNode.classList.toggle('is-good', margin !== null && margin > 0);
      marginNode.classList.toggle('is-bad', margin !== null && margin <= 0);
    }
  };

  const renderCounts = () => {
    const versionNode = document.querySelector('[data-sku-version]');
    const brandCountNode = document.querySelector('[data-sku-brand-count]');
    const unitCountNode = document.querySelector('[data-sku-unit-count]');
    const skuCountNode = document.querySelector('[data-sku-count]');

    if (versionNode) versionNode.textContent = state.database.meta?.version || '1.00.00';
    if (brandCountNode) brandCountNode.textContent = String(state.database.brands.length);
    if (unitCountNode) unitCountNode.textContent = String(state.database.units.length);
    if (skuCountNode) skuCountNode.textContent = String(state.database.skus.length);
    if (approvedLivePdfButton instanceof HTMLButtonElement) {
      approvedLivePdfButton.disabled = state.database.skus.length === 0;
    }
    renderKpis();
  };

  const setText = (selector, value) => {
    const node = document.querySelector(selector);
    if (node) node.textContent = value;
  };

  // The SKU database stores sizes as decimals ("10.0", ASTRA "10.00"); show them like the board (10 ml).
  const plainNumber = (value) => {
    const text = String(value ?? '').trim();
    return /^-?\d+(\.\d+)?$/.test(text) ? String(Number(text)) : text;
  };
  const volumeText = (row) => {
    const volume = plainNumber(row?.volume);
    const unit = String(row?.unit_name ?? '').trim();
    if (!unit || volume.toLowerCase().endsWith(unit.toLowerCase())) return volume;
    return `${volume} ${unit}`.trim();
  };

  const skuDisplayName = (row) => {
    if (!row) return '';
    const name = String(row.product_name || row.base_product_name || '').trim();
    const lower = name.toLowerCase();
    const parts = [name];
    const flavor = String(row.flavor_name || '').trim();
    if (flavor && !lower.includes(flavor.toLowerCase())) parts.push(flavor);
    const volume = volumeText(row);
    if (volume && !lower.replace(/\s+/g, '').includes(volume.toLowerCase().replace(/\s+/g, ''))) parts.push(volume);
    return parts.filter(Boolean).join(' ');
  };

  const skuShortName = (row) => [row.flavor_name, volumeText(row)].filter(Boolean).join(' ');

  // Catalog summary cards and the counts on the section tabs.
  const renderKpis = () => {
    const skus = state.database.skus || [];
    const byBrand = new Map();
    skus.forEach((row) => byBrand.set(row.brand_name || 'Other', (byBrand.get(row.brand_name || 'Other') || 0) + 1));
    setText('[data-sku-kpi-brands]', skus.length
      ? [...byBrand.entries()].sort((a, b) => b[1] - a[1]).map(([brand, count]) => `${brand} ${count.toLocaleString('id-ID')}`).join(' · ')
      : 'No SKUs yet');
    const low = skus.filter((row) => skuStockState(row) === 'is-low');
    setText('[data-sku-kpi-low]', low.length.toLocaleString('id-ID'));
    const lowCard = document.querySelector('[data-sku-kpi-low-card]');
    lowCard?.classList.toggle('is-warn', low.length > 0);
    const lowNames = low.slice(0, 2).map(skuShortName).filter(Boolean);
    setText('[data-sku-kpi-low-meta]', low.length
      ? `${lowNames.join(' · ')}${low.length > lowNames.length ? ` · ${low.length - lowNames.length} more` : ''}`
      : 'Every SKU is above its trigger');
    setText('[data-sku-kpi-ship]', skus.filter((row) => !row.shipping_profile_complete).length.toLocaleString('id-ID'));
    const stockValue = skus.reduce((sum, row) => sum + Math.max(0, Number(row.current_stock ?? row.starting_stock ?? 0)) * Math.max(0, Number(row.cogs || 0)), 0);
    setText('[data-sku-kpi-value]', formatCompactRupiah(stockValue));
    setText('[data-sku-tab-count="catalog"]', skus.length.toLocaleString('id-ID'));
    const pending = [...state.mappingRequests, ...state.requests].filter((request) => request.status === 'pending').length;
    const requestCount = state.mappingRequests.length + state.requests.length;
    setText('[data-sku-tab-count="requests"]', (role === 'branch' ? pending : requestCount).toLocaleString('id-ID'));
    const mappingCount = (state.database.brands || []).reduce((sum, brand) => sum + 1 + (brand.flavors || []).length + (brand.products || []).length, 0) + (state.database.units || []).length;
    setText('[data-sku-tab-count="mappings"]', mappingCount.toLocaleString('id-ID'));
  };

  const formatCompactRupiah = (value) => {
    const amount = Number(value) || 0;
    if (Math.abs(amount) >= 1e6) return `Rp ${new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: amount >= 1e9 ? 2 : 1 }).format(amount)}`;
    return `Rp ${Math.round(amount).toLocaleString('id-ID')}`;
  };

  const removeIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7 7 17"/></svg>';

  const renderMasterChildToken = (kind, brand, item) => {
    const brandId = escapeHtml(brand.id || '');
    const itemId = escapeHtml(item.id || '');
    const itemName = escapeHtml(item.name || '');
    return `
      <span
        class="pp-chip admin-sku-reference-row admin-sku-reference-row-action"
        data-master-token
        aria-expanded="false"
      >
        <code>${escapeHtml(item.code || '--')}</code>
        <span>${itemName}</span>
        ${role === 'branch'
          ? `<button
              type="button"
              class="admin-sku-token-remove pp-chip-remove"
              data-delete-master-kind="${kind}"
              data-delete-master-brand-id="${brandId}"
              data-delete-master-brand-name="${escapeHtml(brand.name || '')}"
              data-delete-master-item-id="${itemId}"
              data-delete-master-item-name="${itemName}"
              aria-label="Remove ${kind} ${itemName}"
              title="Remove ${kind}"
            >${removeIcon}</button>`
          : ''}
      </span>
    `;
  };

  const renderPlainChip = (item) => `
    <span class="pp-chip admin-sku-reference-row">
      <code>${escapeHtml(item.code || '--')}</code>
      <span>${escapeHtml(item.name || '')}</span>
    </span>
  `;

  const renderMasterGroups = (kind, key, emptyLabel) => (state.database.brands.length
    ? state.database.brands.map((brand) => `
        <div class="pp-chip-group admin-sku-brand-block">
          <strong>${escapeHtml(brand.name || '')}</strong>
          <div class="pp-chips admin-sku-reference-list">
            ${(brand[key] || []).length
              ? (brand[key] || []).map((item) => renderMasterChildToken(kind, brand, item)).join('')
              : `<span class="pp-chips-empty">${emptyLabel}</span>`}
          </div>
        </div>
      `).join('')
    : `<span class="pp-chips-empty">${emptyLabel}</span>`);

  const renderMasterLists = () => {
    if (brandList) {
      brandList.innerHTML = state.database.brands.length
        ? state.database.brands.map(renderPlainChip).join('')
        : '<span class="pp-chips-empty">No brands yet.</span>';
    }

    if (unitList) {
      unitList.innerHTML = state.database.units.length
        ? state.database.units.map(renderPlainChip).join('')
        : '<span class="pp-chips-empty">No units yet.</span>';
    }

    if (flavorList) flavorList.innerHTML = renderMasterGroups('flavor', 'flavors', 'No flavours yet.');
    if (productList) productList.innerHTML = renderMasterGroups('product', 'products', 'No products yet.');
  };

  const filteredSkus = () => {
    const search = String(searchInput?.value || '').trim().toLowerCase();
    const brandId = String(filterBrand?.value || '');
    const unitId = String(filterUnit?.value || '');
    const flavorId = String(filterFlavor?.value || '');
    const productId = String(filterProduct?.value || '');

    // "n:Name" (no brand chosen) matches every brand's product or flavour with that name.
    const byName = (kind, value) => {
      if (!value.startsWith('n:')) return null;
      const name = value.slice(2).toLowerCase();
      const keys = new Set();
      (state.database.brands || []).forEach((item) => (item[kind] || []).forEach((entry) => {
        if (String(entry?.name || '').trim().toLowerCase() === name) keys.add(`${item.id}|${entry.id}`);
      }));
      return keys;
    };
    const flavorKeys = byName('flavors', flavorId);
    const productKeys = byName('products', productId);

    return state.database.skus.filter((row) => {
      if (brandId && row.brand_id !== brandId) return false;
      if (unitId && row.unit_id !== unitId) return false;
      if (flavorKeys ? !flavorKeys.has(`${row.brand_id}|${row.flavor_id}`) : (flavorId && row.flavor_id !== flavorId)) return false;
      if (productKeys ? !productKeys.has(`${row.brand_id}|${row.product_id}`) : (productId && row.product_id !== productId)) return false;
      if (!search) return true;

      const haystack = [
        row.sku,
        row.tag,
        row.brand_name,
        row.base_product_name,
        row.product_name,
        row.flavor_name,
        row.unit_name,
        row.astra,
        row.sale_price
      ].join(' ').toLowerCase();

      return haystack.includes(search);
    });
  };

  const renderCogsBatch = (sourceRow) => {
    if (!cogsBatchList) return;
    const key = volumeKey(sourceRow?.volume);
    const productId = String(sourceRow?.product_id || '');
    cogsBatchList.dataset.cogsBatchGroupLabel = cogsGroupLabel(sourceRow);
    const rows = state.database.skus
      .filter((row) => volumeKey(row.volume) === key && String(row.product_id || '') === productId)
      .sort((left, right) => String(left.sku || '').localeCompare(String(right.sku || '')));

    cogsBatchList.innerHTML = rows.length
      ? rows.map((row) => `
          <label class="admin-cogs-batch-row">
            <input
              type="checkbox"
              data-cogs-batch-sku
              value="${escapeHtml(row.sku || '')}"
              checked
            >
            <strong>${escapeHtml(row.sku || '')}</strong>
            <span>${escapeHtml([row.flavor_name || '', row.tag || ''].filter(Boolean).join(' · '))}${row.sku === sourceRow?.sku ? '<small>Opened from this SKU</small>' : ''}</span>
            <em>${escapeHtml(formatCogsMoney(row.cogs ?? 0))}</em>
          </label>
        `).join('')
      : '<p class="admin-empty">No SKUs match this product family and volume.</p>';
    updateCogsBatchCount();
  };

  const renderFilters = () => {
    const selectedBrandId = String(filterBrand?.value || '');
    const selectedUnitId = String(filterUnit?.value || '');
    const selectedFlavorId = String(filterFlavor?.value || '');
    const selectedProductId = String(filterProduct?.value || '');
    const brand = findBrand(selectedBrandId);

    if (filterBrand) {
      filterBrand.innerHTML = buildEntityFilterOptions(state.database.brands || [], 'All');
      setSelectValue(
        filterBrand,
        selectedBrandId,
        state.database.brands.some((item) => item.id === selectedBrandId)
      );
    }

    if (filterUnit) {
      filterUnit.innerHTML = buildEntityFilterOptions(state.database.units || [], 'All');
      setSelectValue(
        filterUnit,
        selectedUnitId,
        state.database.units.some((item) => item.id === selectedUnitId)
      );
    }

    // As on the board, Product and Flavour work before a brand is chosen: without a brand they
    // list every brand's names once and match SKUs by name.
    const nameOptions = (kind) => {
      const names = new Map();
      (state.database.brands || []).forEach((item) => (item[kind] || []).forEach((entry) => {
        const name = String(entry?.name || '').trim();
        if (name && !names.has(name.toLowerCase())) names.set(name.toLowerCase(), name);
      }));
      return ['<option value="">All</option>', ...[...names.values()]
        .sort((a, b) => a.localeCompare(b))
        .map((name) => `<option value="${escapeHtml(`n:${name}`)}">${escapeHtml(name)}</option>`)].join('');
    };
    const nameKnown = (kind, value) => value.startsWith('n:') && (state.database.brands || [])
      .some((item) => (item[kind] || []).some((entry) => String(entry?.name || '').trim().toLowerCase() === value.slice(2).toLowerCase()));

    if (filterFlavor) {
      filterFlavor.disabled = false;
      filterFlavor.title = '';
      filterFlavor.classList.remove('admin-select-needs-brand');
      filterFlavor.innerHTML = brand ? buildEntityFilterOptions(brand.flavors || [], 'All') : nameOptions('flavors');
      setSelectValue(
        filterFlavor,
        selectedFlavorId,
        brand ? (brand.flavors || []).some((item) => item.id === selectedFlavorId) : nameKnown('flavors', selectedFlavorId)
      );
    }

    if (filterProduct) {
      filterProduct.disabled = false;
      filterProduct.title = '';
      filterProduct.classList.remove('admin-select-needs-brand');
      filterProduct.innerHTML = brand ? buildEntityFilterOptions(brand.products || [], 'All') : nameOptions('products');
      setSelectValue(
        filterProduct,
        selectedProductId,
        brand ? (brand.products || []).some((item) => item.id === selectedProductId) : nameKnown('products', selectedProductId)
      );
    }
  };

  const skuStockState = (row) => {
    const stock = Number(row.current_stock ?? row.starting_stock ?? 0);
    const trigger = Number(row.stock_trigger ?? 0);
    if (trigger > 0 && stock <= trigger) return 'is-low';
    if (trigger > 0 && stock <= trigger * 1.5) return 'is-watch';
    return 'is-ok';
  };

  const skuStockLabel = (stateName) => {
    if (stateName === 'is-low') return 'Low';
    if (stateName === 'is-watch') return 'Watch';
    return 'OK';
  };

  const renderPager = (shown, total) => {
    const pages = Math.max(1, Math.ceil(total / skuPageSize));
    if (visibleCountNode) visibleCountNode.textContent = shown.toLocaleString('id-ID');
    setText('[data-sku-total-count]', total.toLocaleString('id-ID'));
    if (pagerText) pagerText.textContent = `${Math.min(state.page + 1, pages)} / ${pages}`;
    if (pagerPrev instanceof HTMLButtonElement) pagerPrev.disabled = state.page <= 0;
    if (pagerNext instanceof HTMLButtonElement) pagerNext.disabled = state.page >= pages - 1;
    pagerPrev?.closest('[data-sku-pager]')?.toggleAttribute('hidden', total <= skuPageSize);
  };

  // Names stay on one line like the board; only names long enough to stretch the table wrap.
  const longName = (value, inClass = false) => (String(value || '').length > 22 ? (inClass ? ' is-long' : ' class="is-long"') : '');

  const renderTable = () => {
    if (!tableBody) return;
    closeSkuRowMenus();
    const allRows = filteredSkus();
    const pageCount = Math.max(1, Math.ceil(allRows.length / skuPageSize));
    state.page = Math.min(Math.max(0, state.page), pageCount - 1);
    const rows = allRows.slice(state.page * skuPageSize, (state.page + 1) * skuPageSize);
    renderPager(rows.length, allRows.length);

    if (!rows.length) {
      tableBody.innerHTML = `<tr><td colspan="13" class="pp-table-empty">${state.database.skus.length
        ? '<strong>No SKUs match these filters</strong><span>Try another search, or set a filter back to All.</span>'
        : '<strong>No SKUs yet</strong><span>Create the first SKU to start the catalog.</span>'}</td></tr>`;
      return;
    }

    tableBody.innerHTML = rows.map((row) => {
      const stock = row.current_stock ?? row.starting_stock ?? 0;
      const trigger = row.stock_trigger ?? 0;
      const stockState = skuStockState(row);
      const skipScan = !!row.skip_scan;
      const shippingDimensions = row.has_package_dimensions
        ? `${Number(row.package_length_cm || 0)}×${Number(row.package_width_cm || 0)}×${Number(row.package_height_cm || 0)} cm`
        : '–';
      const shippingSummary = row.shipping_profile_complete
        ? `${row.unit_weight_grams || 0} g · ${shippingDimensions}`
        : 'Not configured';
      const history = Array.isArray(row.cogs_history) ? [...row.cogs_history] : [];
      history.sort((left, right) => {
        const recordedCompare = String(left.recorded_at || '').localeCompare(String(right.recorded_at || ''));
        return recordedCompare || Number(left.id || 0) - Number(right.id || 0);
      });
      const lastRetroactiveIndex = history.reduce(
        (found, change, index) => String(change.change_mode || '').toLowerCase() === 'retroactive' ? index : found,
        -1
      );
      const nextQuarterStart = String(state.database.meta?.next_quarter_start || '');
      const queuedChanges = history
        .slice(lastRetroactiveIndex + 1)
        .filter((change) => String(change.change_mode || '').toLowerCase() === 'quarterly'
          && String(change.effective_at || '') === nextQuarterStart);
      const queuedChange = queuedChanges.length ? queuedChanges[queuedChanges.length - 1] : null;
      const queuedCogs = queuedChange
        ? `<small class="admin-table-note">${escapeHtml(state.database.meta?.next_quarter_label || 'Next quarter')}: ${escapeHtml(formatCogsMoney(queuedChange.new_price ?? 0))}</small>`
        : '';

      const volumeLabel = volumeText(row);

      return `
      <tr class="admin-sku-row ${stockState}">
        <td data-col="SKU">
          <button
            type="button"
            class="admin-sku-tag-copy pp-copy is-sku"
            data-copy-sku="${escapeHtml(row.sku || '')}"
            aria-label="Copy SKU ${escapeHtml(row.sku || '')}"
            title="Copy SKU"
          ><span class="admin-sku-row-code">${escapeHtml(row.sku || '')}</span></button>
        </td>
        <td data-col="TAG">
          <button
            type="button"
            class="admin-sku-tag-copy pp-copy is-tag"
            data-copy-sku-tag="${escapeHtml(row.tag || '')}"
            aria-label="Copy item tag ${escapeHtml(row.tag || '')}"
            title="Copy tag"
          >${escapeHtml(row.tag || '')}</button>
        </td>
        <td data-col="Brand"${longName(row.brand_name)}><span class="admin-sku-brand-text">${escapeHtml(row.brand_name || '')}</span></td>
        <td data-col="Product" class="pp-name${longName(row.product_name, true)}">${escapeHtml(row.product_name || '')}</td>
        <td data-col="Flavor" class="pp-name${longName(row.flavor_name, true)}">${escapeHtml(row.flavor_name || '')}</td>
        <td data-col="Vol" class="pp-muted">${escapeHtml(volumeLabel)}</td>
        <td data-col="ASTRA" class="is-num">${Number(row.astra) > 0 ? escapeHtml(plainNumber(row.astra)) : '<span class="pp-muted">–</span>'}</td>
        <td data-col="Shipping">
          <button type="button" class="admin-ghost-btn admin-sku-shipping-settings-btn${row.shipping_profile_complete ? ' is-complete' : ''} pp-ship" data-change-shipping="${escapeHtml(row.sku || '')}" aria-label="Open shipment settings for SKU ${escapeHtml(row.sku || '')}" title="${escapeHtml(shippingSummary)}">
            <span>Settings</span>
            <span class="ed-pill ${row.shipping_profile_complete ? 'is-good' : 'is-warn'}">${row.shipping_profile_complete ? 'Ready' : 'Missing size'}</span>
          </button>
          <small class="admin-table-note">${escapeHtml(shippingSummary)}</small>
        </td>
        <td data-col="Stock" class="is-num">
          <span class="admin-sku-stock-pill pp-stock ${stockState}" title="${escapeHtml(skuStockLabel(stockState))}">
            <strong>${escapeHtml(Number(stock).toLocaleString('id-ID'))}</strong>
            <small class="ed-sr">${escapeHtml(skuStockLabel(stockState))}</small>
          </span>
        </td>
        <td data-col="Trigger" class="is-num">${escapeHtml(Number(trigger).toLocaleString('id-ID'))}</td>
        <td data-col="COGS" class="is-num"><strong>${escapeHtml(formatCogsMoney(row.cogs ?? 0))}</strong>${queuedCogs}</td>
        <td data-col="Sale" class="is-num">
          <span class="admin-sku-rupiah-input">
            <span aria-hidden="true">Rp</span>
            <input
              type="text"
              class="admin-sku-cell-input admin-sku-sale-price-input"
              data-inline-sale-price="${escapeHtml(row.sku || '')}"
              data-current-sale-price="${escapeHtml(row.sale_price ?? 0)}"
              inputmode="decimal"
              value="${escapeHtml(formatRupiahInput(row.sale_price ?? 0))}"
              aria-label="Sale price in rupiah for SKU ${escapeHtml(row.sku || '')}"
            >
          </span>
        </td>
        <td data-col="Action">
          <div class="admin-sku-row-menu" data-sku-row-menu>
            <button
              type="button"
              class="admin-ghost-btn admin-sku-row-menu-trigger"
              data-sku-row-menu-trigger
              aria-expanded="false"
              aria-haspopup="menu"
              aria-label="Open SKU action menu"
            >Actions</button>
            <div class="admin-sku-row-menu-panel" role="menu" data-sku-row-menu-panel hidden>
              <button type="button" role="menuitem" class="admin-menu-item admin-sku-barcode-download" data-open-barcode="${escapeHtml(row.sku || '')}">
                <span>Barcode</span><kbd>SVG</kbd>
              </button>
              <button type="button" role="menuitem" class="admin-menu-item" data-change-product-name="${escapeHtml(row.sku || '')}">Product name</button>
              ${role === 'branch' ? `<button type="button" class="admin-menu-item" data-change-astra="${escapeHtml(row.sku || '')}" role="menuitem">ASTRA</button>` : ''}
              <button type="button" role="menuitem" class="admin-menu-item" data-change-shipping="${escapeHtml(row.sku || '')}">Shipping profile</button>
              <button type="button" role="menuitem" class="admin-menu-item" data-change-inventory="${escapeHtml(row.sku || '')}">Inventory</button>
              <button type="button" role="menuitem" class="admin-menu-item" data-change-sale-price="${escapeHtml(row.sku || '')}">Sale price</button>
              ${role === 'branch' ? `<i class="pp-menu-sep" role="separator"></i><button type="button" role="menuitem" class="admin-menu-item admin-menu-item-danger" data-delete-sku="${escapeHtml(row.sku || '')}"><span>Hide SKU</span><kbd>Branch</kbd></button>` : ''}
              <i class="pp-menu-sep" role="separator"></i>
              <label class="pp-switch pp-menu-switch" title="${role === 'branch' ? 'Store Ops packs it without scanning' : 'Changing Skip scan needs the permission to approve SKUs'}">
                <span>Skip scan</span>
                <input
                  type="checkbox"
                  role="switch"
                  data-change-skip-scan="${escapeHtml(row.sku || '')}"
                  ${skipScan ? 'checked' : ''}
                  ${role === 'branch' ? '' : 'disabled'}
                  aria-label="Skip Scan for SKU ${escapeHtml(row.sku || '')}"
                >
                <small>Store Ops packs it without scanning</small>
              </label>
            </div>
          </div>
        </td>
      </tr>
    `;
    }).join('');
  };

  const requestStatusLabel = (request) => {
    if (request.status === 'approved') return 'Approved';
    if (request.status === 'denied') return 'Denied';
    return 'Pending';
  };

  const mappingTypeLabel = (type) => ({
    brand: 'Brand',
    unit: 'Unit',
    flavor: 'Flavour',
    product: 'Product'
  }[type] || 'Mapping');

  const requestTone = (request) => (request.status === 'approved' ? 'is-good' : request.status === 'denied' ? 'is-muted' : 'is-warn');
  const requestStateLabel = (request) => (request.status === 'approved' ? 'Approved' : request.status === 'denied' ? 'Denied' : 'Waiting');

  const renderRequestCard = ({ request, title, meta, actions, result }) => `
      <article class="admin-request-card pp-request ${requestTone(request)}">
        <div class="pp-request-head">
          <strong>${title}</strong>
          <span class="pp-request-state">${escapeHtml(requestStateLabel(request))}</span>
        </div>
        <span class="pp-request-meta">${meta}</span>
        ${request.decision_notes ? `<p class="pp-request-note">“${escapeHtml(request.decision_notes)}”</p>` : ''}
        ${result ? `<p class="admin-request-result pp-request-note">${result}</p>` : ''}
        ${actions ? `<div class="pp-request-actions">${actions}</div>` : ''}
      </article>
    `;

  const renderRequests = () => {
    if (!requestList) return;

    if (!state.mappingRequests.length && !state.requests.length) {
      requestList.innerHTML = `<p class="admin-empty">${role === 'branch' ? 'No requests yet.' : 'You have not submitted any mapping requests yet.'}</p>`;
      return;
    }

    const mappingCards = state.mappingRequests.map((request) => renderRequestCard({
      request,
      title: `${escapeHtml(mappingTypeLabel(request.mapping_type))} · ${escapeHtml(request.proposed_name || '')}`,
      meta: `${escapeHtml(request.brand_name ? `${request.brand_name} · ` : 'Global mapping · ')}${escapeHtml(request.requester_username || username)} · ${escapeHtml(requestDate(request.created_at))}`,
      actions: role === 'branch' && request.status === 'pending'
        ? `<button type="button" class="admin-primary-btn admin-sku-action-btn" data-approve-mapping-request="${request.id}"><span>Approve</span></button>
           <button type="button" class="admin-ghost-btn admin-sku-action-btn" data-deny-mapping-request="${request.id}"><span>Deny</span></button>`
        : '',
      result: request.status === 'approved' ? 'Mapping is live' : request.status === 'denied' ? 'Request denied' : ''
    })).join('');

    const legacySkuCards = state.requests.map((request) => renderRequestCard({
      request,
      title: `${escapeHtml(request.brand_name || '')} · ${escapeHtml(request.product_name || '')} · ${escapeHtml(request.flavor_name || '')} · ${escapeHtml(request.volume || '')} ${escapeHtml(request.unit_name || '')}`,
      meta: `Legacy SKU request ${escapeHtml(request.proposed_sku || '')} · ${escapeHtml(role === 'branch' ? (request.requester_username || '') : username)} · ${escapeHtml(requestDate(request.created_at))}`,
      actions: role === 'branch' && request.status === 'pending'
        ? `<button type="button" class="admin-primary-btn admin-sku-action-btn" data-approve-request="${request.id}"><span>Approve…</span></button>
           <button type="button" class="admin-ghost-btn admin-sku-action-btn" data-deny-request="${request.id}"><span>Deny</span></button>`
        : '',
      result: request.status === 'approved' && request.approved_sku
        ? `Live SKU: ${escapeHtml(request.approved_sku)}`
        : request.status === 'denied' ? 'Request denied' : ''
    })).join('');

    requestList.innerHTML = mappingCards + legacySkuCards;
  };

  const hiddenSkuList = document.querySelector('[data-hidden-sku-list]');
  const hiddenSkuError = document.querySelector('[data-hidden-sku-error]');
  const renderHiddenSkus = () => {
    const hidden = state.database.hidden_skus || [];
    setText('[data-sku-tab-count="hidden"]', hidden.length.toLocaleString('id-ID'));
    if (!hiddenSkuList) return;
    if (!hidden.length) {
      hiddenSkuList.innerHTML = '<p class="admin-empty">No hidden SKUs.</p>';
      return;
    }
    hiddenSkuList.innerHTML = hidden.map((row) => `
      <article class="admin-request-card pp-request">
        <div class="pp-request-head">
          <strong>${escapeHtml(row.tag || row.sku)}</strong>
          <span class="pp-request-state">Hidden</span>
        </div>
        <span class="pp-request-meta">${escapeHtml(`${row.brand_name || ''} · ${skuDisplayName(row)} · SKU ${row.sku}`)}</span>
        <span class="pp-request-meta">${escapeHtml(`Hidden ${requestDate(row.hidden_at)}${row.hidden_by ? ` by ${row.hidden_by}` : ''} · ${Number(row.current_stock || 0).toLocaleString('id-ID')} in stock`)}</span>
        ${role === 'branch' ? `<div class="pp-request-actions"><button type="button" class="admin-primary-btn admin-sku-action-btn" data-restore-sku="${escapeHtml(row.sku)}"><span>Restore</span></button></div>` : ''}
      </article>
    `).join('');
  };

  hiddenSkuList?.addEventListener('click', async (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-restore-sku]') : null;
    if (!(button instanceof HTMLButtonElement) || button.disabled) return;
    setError(hiddenSkuError, '');
    button.disabled = true;
    try {
      await postAction({ action: 'restore_sku', sku: button.dataset.restoreSku || '' });
    } catch (error) {
      button.disabled = false;
      setError(hiddenSkuError, error instanceof Error ? error.message : 'Could not restore this SKU.');
    }
  });

  const renderAll = () => {
    renderCounts();
    renderHiddenSkus();
    refreshBrandSelects();
    refreshUnitSelect();
    refreshBrandBoundSelects();
    renderPreview();
    renderMasterLists();
    renderFilters();
    renderTable();
    renderRequests();
  };

  const loadDatabase = async () => {
    const payload = await requestJson();
    state.database = payload.database || state.database;
    state.requests = payload.requests || [];
    state.mappingRequests = payload.mapping_requests || [];
    renderAll();
  };

  const postAction = async (body) => {
    const payload = await requestJson({
      method: 'POST',
      body
    });
    state.database = payload.database || state.database;
    state.requests = payload.requests || state.requests;
    state.mappingRequests = payload.mapping_requests || state.mappingRequests;
    renderAll();
    return payload;
  };

  const normalizeSalePriceInput = (value) => {
    const raw = String(value ?? '')
      .trim()
      .replace(/^rp\s*/i, '')
      .replace(/\s+/g, '');
    let normalized = raw;
    if (/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/.test(raw)) {
      normalized = raw.replace(/\./g, '').replace(',', '.');
    } else if (raw.includes(',')) {
      normalized = raw.replace(/\./g, '').replace(',', '.');
    }
    const amount = Number(normalized);
    if (!Number.isFinite(amount) || amount < 0) return null;
    return amount.toFixed(2);
  };

  const saveInlineSalePrice = async (input) => {
    const sku = input.dataset.inlineSalePrice || '';
    if (!sku || input.dataset.salePriceSaving === '1') return;

    const previousValue = input.dataset.currentSalePrice || '0.00';
    const nextValue = normalizeSalePriceInput(input.value);
    if (nextValue === null) {
      input.value = formatRupiahInput(previousValue);
      showCopyMessage('Sale price must be zero or higher.', true, 'center');
      return;
    }

    input.value = formatRupiahInput(nextValue);
    if (nextValue === normalizeSalePriceInput(previousValue)) return;

    input.dataset.salePriceSaving = '1';
    input.disabled = true;

    try {
      await postAction({
        action: 'change_sale_price',
        sku,
        sale_price: nextValue
      });
      showCopyMessage(`Sale price saved for ${sku}.`, false, 'center');
    } catch (error) {
      input.value = formatRupiahInput(previousValue);
      showCopyMessage(error instanceof Error ? error.message : 'Unable to change sale price.', true, 'center');
    } finally {
      input.disabled = false;
      delete input.dataset.salePriceSaving;
    }
  };

  const bindMasterForm = (selector, buildBody) => {
    const form = document.querySelector(selector);
    if (!(form instanceof HTMLFormElement)) return;

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      setError(masterError, '');

      try {
        const formData = new window.FormData(form);
        await postAction(buildBody(formData));
        form.reset();
        applySharedBrandSelection(resolveSelectedBrandId());
        refreshBrandBoundSelects();
        renderPreview();
      } catch (error) {
        setError(masterError, error instanceof Error ? error.message : 'Unable to save.');
      }
    });
  };

  const closeCogsModal = () => {
    if (!cogsModal) return;
    cogsModal.hidden = true;
    cogsForm?.reset();
    if (cogsBatchList) {
      cogsBatchList.innerHTML = '';
      delete cogsBatchList.dataset.cogsBatchGroupLabel;
    }
    const retroConfirm = cogsForm?.querySelector('[data-cogs-retro-confirm]');
    if (retroConfirm instanceof HTMLInputElement) retroConfirm.checked = false;
    updateCogsBatchCount();
    syncCogsFields();
    setError(cogsError, '');
  };

  const closeSalePriceModal = () => {
    if (!salePriceModal) return;
    salePriceModal.hidden = true;
    salePriceForm?.reset();
    setError(salePriceError, '');
  };

  const closeProductNameModal = () => {
    if (!productNameModal) return;
    productNameModal.hidden = true;
    productNameForm?.reset();
    setError(productNameError, '');
  };

  const closeAstraModal = () => {
    if (!astraModal) return;
    astraModal.hidden = true;
    astraForm?.reset();
    setError(astraError, '');
  };

  const closeShippingModal = () => {
    if (!shippingModal) return;
    shippingModal.hidden = true;
    shippingForm?.reset();
    setError(shippingError, '');
  };

  const closeInventoryModal = () => {
    if (!inventoryModal) return;
    inventoryModal.hidden = true;
    inventoryForm?.reset();
    if (inventoryAction instanceof HTMLSelectElement) inventoryAction.value = 'set_total';
    syncInventoryFields();
    setError(inventoryError, '');
  };

  const openCogsModal = (sku) => {
    if (!(cogsForm instanceof HTMLFormElement) || !cogsModal) return;
    const row = state.database.skus.find((item) => item.sku === sku);
    if (!row) return;

    cogsForm.elements.sku.value = row.sku || '';
    cogsForm.elements.old_price.value = String(row.cogs ?? 0);
    cogsForm.elements.new_price.value = String(row.cogs ?? 0);
    const quarterlyMode = cogsForm.querySelector('[name="change_mode"][value="quarterly"]');
    if (quarterlyMode instanceof HTMLInputElement) quarterlyMode.checked = true;
    const retroConfirm = cogsForm.querySelector('[data-cogs-retro-confirm]');
    if (retroConfirm instanceof HTMLInputElement) retroConfirm.checked = false;
    const setContext = (selector, value) => {
      const node = cogsForm.querySelector(selector);
      if (node) node.textContent = value || '—';
    };
    setContext('[data-cogs-source-sku]', row.sku || '');
    setContext('[data-cogs-product]', productFamilyLabel(row));
    const multiplier = cogsMultiplier(row);
    const volumeLabel = `${row.volume || ''}${row.unit_name ? ` ${row.unit_name}` : ''}`.trim();
    setContext('[data-cogs-volume]', `${volumeLabel}${multiplier > 1 ? ` · ${multiplier.toLocaleString('id-ID', { maximumFractionDigits: 2 })}× ASTRA` : ' · Base unit'}`);
    renderCogsBatch(row);
    syncCogsFields();
    setError(cogsError, '');
    cogsModal.hidden = false;
    window.requestAnimationFrame(() => {
      const newPrice = cogsForm.elements.new_price;
      if (newPrice instanceof HTMLInputElement) {
        newPrice.focus();
        newPrice.select();
      }
    });
  };

  const openSalePriceModal = (sku) => {
    if (!(salePriceForm instanceof HTMLFormElement) || !salePriceModal) return;
    const row = state.database.skus.find((item) => item.sku === sku);
    if (!row) return;

    salePriceForm.elements.sku.value = row.sku || '';
    salePriceForm.elements.sku_display.value = row.sku || '';
    salePriceForm.elements.sale_price.value = String(row.sale_price ?? 0);
    setText('[data-sale-price-title]', `Sale price · ${skuDisplayName(row) || row.sku}`);
    setError(salePriceError, '');
    salePriceModal.hidden = false;
  };

  const openProductNameModal = (sku) => {
    if (!(productNameForm instanceof HTMLFormElement) || !productNameModal) return;
    const row = state.database.skus.find((item) => item.sku === sku);
    if (!row) return;

    productNameForm.elements.sku.value = row.sku || '';
    productNameForm.elements.brand_display.value = row.brand_name || '';
    productNameForm.elements.flavor_display.value = row.flavor_name || '';
    productNameForm.elements.base_product_name.value = row.base_product_name || row.product_name || '';
    productNameForm.elements.product_name.value = row.product_name || row.base_product_name || '';
    setError(productNameError, '');
    productNameModal.hidden = false;
  };

  const openAstraModal = (sku) => {
    if (!(astraForm instanceof HTMLFormElement) || !astraModal) return;
    const row = state.database.skus.find((item) => item.sku === sku);
    if (!row) return;

    astraForm.elements.sku.value = row.sku || '';
    astraForm.elements.sku_display.value = row.sku || '';
    astraForm.elements.volume_display.value = String(row.volume || '');
    astraForm.elements.astra.value = String(row.astra || row.volume || '');
    setError(astraError, '');
    astraModal.hidden = false;
  };

  const openShippingModal = (sku) => {
    if (!(shippingForm instanceof HTMLFormElement) || !shippingModal) return;
    const row = state.database.skus.find((item) => item.sku === sku);
    if (!row) return;

    shippingForm.elements.sku.value = row.sku || '';
    shippingForm.elements.sku_display.value = row.sku || '';
    const baseRow = state.database.skus.find((item) => (
      item.brand_id === row.brand_id
      && item.product_id === row.product_id
      && item.unit_id === row.unit_id
      && Number(item.astra || 0) === Number(row.astra || 0)
      && Number(item.volume || 0) === Number(item.astra || 0)
    ));
    shippingForm.elements.base_sku_display.value = baseRow?.sku || 'Base SKU not created';
    shippingForm.elements.volume_display.value = String(row.volume || '');
    shippingForm.elements.astra_display.value = String(row.astra || '');
    shippingForm.elements.unit_weight_display.value = row.unit_weight_grams > 0
      ? `${row.unit_weight_grams} g (${row.volume} ÷ ${row.astra} ASTRA)`
      : 'Incomplete';
    shippingForm.elements.astra_weight_grams.value = row.astra_weight_grams > 0 ? String(row.astra_weight_grams) : '';
    shippingForm.elements.package_length_cm.value = Number(row.package_length_cm || 0) > 0 ? String(Number(row.package_length_cm)) : '';
    shippingForm.elements.package_width_cm.value = Number(row.package_width_cm || 0) > 0 ? String(Number(row.package_width_cm)) : '';
    shippingForm.elements.package_height_cm.value = Number(row.package_height_cm || 0) > 0 ? String(Number(row.package_height_cm)) : '';
    setText('[data-shipping-title]', `Shipping · ${skuDisplayName(row) || row.sku}`);
    setText('[data-shipping-sub]', row.astra ? `ASTRA ${row.astra} · weight is shared with SKUs on the same ASTRA` : 'Weight is shared with SKUs on the same ASTRA');
    setError(shippingError, '');
    shippingModal.hidden = false;
  };

  const syncShippingWeightPreview = () => {
    if (!(shippingForm instanceof HTMLFormElement)) return;
    const volume = Number(shippingForm.elements.volume_display?.value || 0);
    const astra = Number(shippingForm.elements.astra_display?.value || 0);
    const baseWeight = Number(shippingForm.elements.astra_weight_grams?.value || 0);
    if (volume <= 0 || astra <= 0 || baseWeight <= 0) {
      shippingForm.elements.unit_weight_display.value = 'Incomplete';
      return;
    }
    shippingForm.elements.unit_weight_display.value = `${Math.ceil((volume / astra) * baseWeight)} g (${volume} ÷ ${astra} ASTRA)`;
  };

  const openInventoryModal = (sku) => {
    if (!(inventoryForm instanceof HTMLFormElement) || !inventoryModal) return;
    const row = state.database.skus.find((item) => item.sku === sku);
    if (!row) return;

    inventoryForm.elements.sku.value = row.sku || '';
    inventoryForm.elements.sku_display.value = row.sku || '';
    if (inventoryForm.elements.base_stock_sku_display) {
      inventoryForm.elements.base_stock_sku_display.value = String(row.base_stock_sku || row.sku || '');
    }
    if (inventoryForm.elements.base_stock_display) {
      inventoryForm.elements.base_stock_display.value = String(row.base_current_stock ?? row.current_stock ?? row.starting_stock ?? 0);
    }
    inventoryForm.elements.current_stock_display.value = String(row.current_stock ?? row.starting_stock ?? 0);
    setText('[data-inventory-title]', `Inventory · ${skuDisplayName(row) || row.sku}`);
    setText('[data-inventory-sub]', `Base stock SKU ${row.base_stock_sku || row.sku} · ${Number(row.current_stock ?? row.starting_stock ?? 0).toLocaleString('id-ID')} sellable now`);
    // The board opens on Add (units received against a PO); Set and Subtract are one tap away.
    if (inventoryAction instanceof HTMLSelectElement) inventoryAction.value = 'add_stock';
    inventoryForm.elements.new_stock.value = String(row.base_current_stock ?? row.current_stock ?? row.starting_stock ?? 0);
    inventoryForm.elements.quantity_to_add.value = '';
    inventoryForm.elements.quantity_to_subtract.value = '';
    inventoryForm.elements.po_number.value = '';
    syncInventoryFields();
    setError(inventoryError, '');
    inventoryModal.hidden = false;
  };

  const closeApprovalModal = () => {
    if (!approvalModal) return;
    approvalModal.hidden = true;
    approvalForm?.reset();
    state.activeApprovalRequestId = null;
    if (approvalSummary) approvalSummary.textContent = 'Waiting for request selection';
    if (approvalRequester) approvalRequester.textContent = 'Requester';
    setError(approvalError, '');
  };

  const closeDeleteModal = () => {
    if (!deleteModal) return;
    deleteModal.hidden = true;
    deleteForm?.reset();
    state.pendingDelete = null;
    if (deleteSummary) deleteSummary.textContent = 'Waiting for selection';
    setError(deleteError, '');
  };

  const openBranchTierModal = () => {
    if (!branchTierModal) return;
    branchTierModal.hidden = false;
    if (branchTierKeyInput instanceof HTMLInputElement) {
      window.setTimeout(() => branchTierKeyInput.focus(), 0);
    }
  };

  const closeBranchTierModal = () => {
    if (!branchTierModal) return;
    branchTierModal.hidden = true;
    if (branchTierKeyInput instanceof HTMLInputElement) branchTierKeyInput.value = '';
  };

  const openDeleteModal = (pendingDelete) => {
    if (!(deleteForm instanceof HTMLFormElement) || !deleteModal) return;
    state.pendingDelete = pendingDelete;
    deleteForm.reset();
    if (deleteSummary) deleteSummary.textContent = pendingDelete.summary || 'Confirm removal';
    const isSku = pendingDelete.action === 'delete_sku';
    const skuRow = isSku ? state.database.skus.find((item) => item.sku === pendingDelete.sku) : null;
    setText('[data-delete-title]', isSku ? `Hide ${skuRow?.tag || pendingDelete.sku}?` : 'Remove this mapping?');
    setText('[data-delete-submit]', isSku ? 'Hide SKU' : 'Remove');
    setError(deleteError, '');
    deleteModal.hidden = false;
    deleteForm.elements.password?.focus();
  };

  const openApprovalModal = (requestId) => {
    if (!(approvalForm instanceof HTMLFormElement) || !approvalModal) return;
    const request = state.requests.find((item) => Number(item.id) === Number(requestId));
    if (!request) return;

    state.activeApprovalRequestId = request.id;
    approvalForm.elements.request_id.value = String(request.id);
    approvalForm.elements.tag.value = '';
    approvalForm.elements.starting_stock.value = '0';
    approvalForm.elements.stock_trigger.value = '0';
    approvalForm.elements.astra.value = request.astra || request.volume || '';
    approvalForm.elements.astra_weight_grams.value = '';
    approvalForm.elements.package_length_cm.value = '';
    approvalForm.elements.package_width_cm.value = '';
    approvalForm.elements.package_height_cm.value = '';
    approvalForm.elements.cogs.value = '';
    approvalForm.elements.sale_price.value = '';
    approvalForm.elements.decision_notes.value = '';

    if (approvalSummary) {
      // "ZERO Matcha 500 g": the brand is left out when the product name already starts with it.
      const brandName = String(request.brand_name || '').trim();
      const productName = String(request.product_name || '').trim();
      const brandPart = brandName && productName.toLowerCase().startsWith(brandName.toLowerCase()) ? '' : brandName;
      approvalSummary.textContent = `Approve · ${brandPart} ${productName} ${request.flavor_name} ${request.volume} ${request.unit_name}`.replace(/\s+/g, ' ').trim();
    }
    if (approvalRequester) {
      approvalRequester.textContent = `Requested by ${request.requester_username} · ${requestDate(request.created_at)} · proposed SKU ${request.proposed_sku}`;
    }

    setError(approvalError, '');
    approvalModal.hidden = false;
  };

  const setupIsComplete = () => {
    if (!isPrimarySelectionComplete()) return false;
    if (!(setupForm instanceof HTMLFormElement)) return false;
    if (String(setupForm.elements.astra?.value || '').trim() === '') return false;
    const dimensions = ['package_length_cm', 'package_width_cm', 'package_height_cm']
      .map((name) => Number(setupForm.elements[name]?.value || 0));
    if (dimensions.some((value) => value > 0) && !dimensions.every((value) => value > 0)) return false;
    return String(setupForm.elements.tag?.value || '').trim() !== '';
  };

  const mappingMutation = (type, formData) => ({
    action: role === 'branch' ? `add_${type}` : 'submit_mapping_request',
    mapping_type: type,
    brand_id: formData.get('brand_id'),
    name: formData.get('name')
  });

  bindMasterForm('[data-add-brand-form]', (formData) => mappingMutation('brand', formData));

  bindMasterForm('[data-add-unit-form]', (formData) => mappingMutation('unit', formData));

  bindMasterForm('[data-add-flavor-form]', (formData) => mappingMutation('flavor', formData));

  bindMasterForm('[data-add-product-form]', (formData) => mappingMutation('product', formData));

  activePrimaryForm()?.addEventListener('input', renderPreview);
  const handleBrandSelectionChange = (event) => {
    const target = event.target;
    if (!(target instanceof HTMLSelectElement)) return;
    applySharedBrandSelection(String(target.value || ''));
    refreshBrandBoundSelects();
    renderPreview();
  };

  allBrandSelects().forEach((select) => {
    select.addEventListener('change', handleBrandSelectionChange);
  });
  inventoryAction?.addEventListener('change', syncInventoryFields);
  cogsBatchList?.addEventListener('change', updateCogsBatchCount);
  cogsForm?.elements.new_price?.addEventListener('input', updateCogsReview);
  cogsForm?.querySelector('[data-cogs-retro-confirm]')?.addEventListener('change', updateCogsReview);
  cogsForm?.querySelector('[data-cogs-select-all]')?.addEventListener('click', () => {
    cogsBatchList?.querySelectorAll('[data-cogs-batch-sku]').forEach((input) => {
      if (input instanceof HTMLInputElement) input.checked = true;
    });
    updateCogsBatchCount();
  });
  cogsForm?.querySelector('[data-cogs-clear-all]')?.addEventListener('click', () => {
    cogsBatchList?.querySelectorAll('[data-cogs-batch-sku]').forEach((input) => {
      if (input instanceof HTMLInputElement) input.checked = false;
    });
    updateCogsBatchCount();
  });
  unitSelect?.addEventListener('change', renderPreview);
  flavorSelect?.addEventListener('change', renderPreview);
  productSelect?.addEventListener('change', renderPreview);

  document.querySelector('[data-continue-apply]')?.addEventListener('click', () => {
    setError(setupError, '');
    if (!setupIsComplete()) {
      setError(setupError, 'Complete the SKU fields. Enter all three dimensions if you use package dimensions.');
      return;
    }

    if (applyPanel) {
      applyPanel.hidden = false;
      const applyCollapse = applyPanel.querySelector('.admin-sku-collapse');
      if (applyCollapse instanceof HTMLDetailsElement) applyCollapse.open = true;
    }
    applyPanel?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });

  document.querySelector('[data-back-setup]')?.addEventListener('click', () => {
    if (applyPanel) applyPanel.hidden = true;
    setupForm?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });

  applyForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    setError(applyError, '');
    setError(setupError, '');

    if (!(setupForm instanceof HTMLFormElement) || !(applyForm instanceof HTMLFormElement)) return;

    if (!setupIsComplete()) {
      setError(setupError, 'Finish “What is it?” first: brand, product, flavour, unit, volume, ASTRA and tag. Enter all three shipping sizes or none.');
      setupForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }

    try {
      const setupData = new window.FormData(setupForm);
      const applyData = new window.FormData(applyForm);
      await postAction({
        action: 'create_sku',
        brand_id: setupData.get('brand_id'),
        unit_id: setupData.get('unit_id'),
        volume: setupData.get('volume'),
        astra: setupData.get('astra'),
        astra_weight_grams: setupData.get('astra_weight_grams'),
        package_length_cm: setupData.get('package_length_cm'),
        package_width_cm: setupData.get('package_width_cm'),
        package_height_cm: setupData.get('package_height_cm'),
        flavor_id: setupData.get('flavor_id'),
        product_id: setupData.get('product_id'),
        tag: String(setupData.get('tag') || '').toUpperCase().replace(/\s+/g, '_'),
        starting_stock: applyData.get('starting_stock'),
        stock_trigger: applyData.get('stock_trigger'),
        cogs: parseRupiahField(applyData.get('cogs')) ?? applyData.get('cogs'),
        sale_price: parseRupiahField(applyData.get('sale_price')) ?? applyData.get('sale_price')
      });

      applyForm.reset();
      applySharedBrandSelection(resolveSelectedBrandId());
      refreshBrandBoundSelects();
      renderPreview();
      showCopyMessage('SKU pushed to the live database.', false, 'center');
    } catch (error) {
      setError(applyError, error instanceof Error ? error.message : 'Unable to create SKU.');
    }
  });

  requestList?.addEventListener('click', async (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) return;

    const approveMappingButton = target.closest('[data-approve-mapping-request]');
    if (approveMappingButton instanceof HTMLButtonElement) {
      setError(requestError, '');
      try {
        await postAction({
          action: 'approve_mapping_request',
          request_id: approveMappingButton.dataset.approveMappingRequest,
          decision_notes: 'Approved by Branch'
        });
      } catch (error) {
        setError(requestError, error instanceof Error ? error.message : 'Unable to approve mapping request.');
      }
      return;
    }

    const denyMappingButton = target.closest('[data-deny-mapping-request]');
    if (denyMappingButton instanceof HTMLButtonElement) {
      setError(requestError, '');
      try {
        await postAction({
          action: 'deny_mapping_request',
          request_id: denyMappingButton.dataset.denyMappingRequest,
          decision_notes: 'Denied by Branch'
        });
      } catch (error) {
        setError(requestError, error instanceof Error ? error.message : 'Unable to deny mapping request.');
      }
      return;
    }

    const approveButton = target.closest('[data-approve-request]');
    if (approveButton instanceof HTMLButtonElement) {
      openApprovalModal(approveButton.dataset.approveRequest || '');
      return;
    }

    const denyButton = target.closest('[data-deny-request]');
    if (denyButton instanceof HTMLButtonElement) {
      setError(requestError, '');
      try {
        await postAction({
          action: 'deny_request',
          request_id: denyButton.dataset.denyRequest,
          decision_notes: 'Denied by Branch'
        });
      } catch (error) {
        setError(requestError, error instanceof Error ? error.message : 'Unable to deny request.');
      }
    }
  });

  tableBody?.addEventListener('click', async (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) return;

    const copySkuButton = target.closest('[data-copy-sku]');
    if (copySkuButton instanceof HTMLButtonElement) {
      closeSkuRowMenus();
      const sku = copySkuButton.dataset.copySku || '';
      if (!sku) return;

      try {
        await copyTextToClipboard(sku);
        showCopyMessage(`Copied SKU: ${sku}`, false, 'center');
      } catch (_error) {
        showCopyMessage('Unable to copy SKU.', true, 'center');
      }
      return;
    }

    const copyTagButton = target.closest('[data-copy-sku-tag]');
    if (copyTagButton instanceof HTMLButtonElement) {
      closeSkuRowMenus();
      const itemTag = copyTagButton.dataset.copySkuTag || '';
      if (!itemTag) return;

      try {
        await copyTextToClipboard(itemTag);
        showCopyMessage(`Copied item tag: ${itemTag}`, false, 'center');
      } catch (_error) {
        showCopyMessage('Unable to copy item tag.', true, 'center');
      }
      return;
    }

    const rowMenuTrigger = target.closest('[data-sku-row-menu-trigger]');
    if (rowMenuTrigger instanceof HTMLButtonElement) {
      const menu = rowMenuTrigger.closest('[data-sku-row-menu]');
      const panel = menu?.querySelector('[data-sku-row-menu-panel]');
      const willOpen = panel instanceof HTMLElement ? panel.hidden : false;
      closeSkuRowMenus();
      if (panel instanceof HTMLElement && willOpen) {
        panel.hidden = false;
        rowMenuTrigger.setAttribute('aria-expanded', 'true');
        reserveSkuRowMenuSpace(panel);
      }
      return;
    }

    const barcodeButton = target.closest('[data-open-barcode]');
    if (barcodeButton instanceof HTMLButtonElement) {
      closeSkuRowMenus();
      const sku = barcodeButton.dataset.openBarcode || '';
      try {
        openBarcodeModal(sku);
      } catch (error) {
        showCopyMessage(error instanceof Error ? error.message : 'Unable to open barcode styles.', true, 'center');
      }
      return;
    }

    const productNameButton = target.closest('[data-change-product-name]');
    if (productNameButton instanceof HTMLButtonElement) {
      closeSkuRowMenus();
      openProductNameModal(productNameButton.dataset.changeProductName || '');
      return;
    }

    const astraButton = target.closest('[data-change-astra]');
    if (astraButton instanceof HTMLButtonElement) {
      closeSkuRowMenus();
      openAstraModal(astraButton.dataset.changeAstra || '');
      return;
    }

    const shippingButton = target.closest('[data-change-shipping]');
    if (shippingButton instanceof HTMLButtonElement) {
      closeSkuRowMenus();
      openShippingModal(shippingButton.dataset.changeShipping || '');
      return;
    }

    const inventoryButton = target.closest('[data-change-inventory]');
    if (inventoryButton instanceof HTMLButtonElement) {
      closeSkuRowMenus();
      openInventoryModal(inventoryButton.dataset.changeInventory || '');
      return;
    }

    const cogsButton = target.closest('[data-change-cogs]');
    if (cogsButton instanceof HTMLButtonElement) {
      closeSkuRowMenus();
      openCogsModal(cogsButton.dataset.changeCogs || '');
      return;
    }

    const salePriceButton = target.closest('[data-change-sale-price]');
    if (salePriceButton instanceof HTMLButtonElement) {
      closeSkuRowMenus();
      openSalePriceModal(salePriceButton.dataset.changeSalePrice || '');
      return;
    }

    const deleteButton = target.closest('[data-delete-sku]');
    if (!(deleteButton instanceof HTMLButtonElement)) return;
    closeSkuRowMenus();
    const sku = deleteButton.dataset.deleteSku || '';
    const row = state.database.skus.find((item) => item.sku === sku);
    const label = row ? `${row.sku} (${row.tag || row.product_name || 'untagged'})` : sku;
    openDeleteModal({
      action: 'delete_sku',
      sku,
      summary: `${row ? `${skuDisplayName(row)} (SKU ${row.sku})` : label} leaves the catalog and every picker. Its orders, purchases, stock and COGS history are kept, and you can restore it from Hidden.`
    });
  });

  tableBody?.addEventListener('change', async (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const salePriceInput = target?.closest('[data-inline-sale-price]');
    if (salePriceInput instanceof HTMLInputElement) {
      await saveInlineSalePrice(salePriceInput);
      return;
    }

    const skipScanInput = target?.closest('[data-change-skip-scan]');
    if (!(skipScanInput instanceof HTMLInputElement) || role !== 'branch') return;

    const sku = skipScanInput.dataset.changeSkipScan || '';
    const nextValue = skipScanInput.checked;
    skipScanInput.disabled = true;
    setError(requestError, '');

    try {
      await postAction({
        action: 'change_skip_scan',
        sku,
        skip_scan: nextValue
      });
      showCopyMessage(`Skip Scan ${nextValue ? 'enabled' : 'disabled'} for ${sku}.`, false, 'center');
    } catch (error) {
      skipScanInput.checked = !nextValue;
      setError(requestError, error instanceof Error ? error.message : 'Unable to update Skip Scan.');
    } finally {
      skipScanInput.disabled = false;
    }
  });

  tableBody?.addEventListener('focusin', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const salePriceInput = target?.closest('[data-inline-sale-price]');
    if (salePriceInput instanceof HTMLInputElement) {
      salePriceInput.select();
    }
  });

  tableBody?.addEventListener('keydown', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const salePriceInput = target?.closest('[data-inline-sale-price]');
    if (!(salePriceInput instanceof HTMLInputElement)) return;

    if (event.key === 'Enter') {
      event.preventDefault();
      void saveInlineSalePrice(salePriceInput);
      salePriceInput.blur();
    }

    if (event.key === 'Escape') {
      event.preventDefault();
      salePriceInput.value = formatRupiahInput(salePriceInput.dataset.currentSalePrice || '0.00');
      salePriceInput.blur();
    }
  });

  [flavorList, productList].forEach((list) => {
    list?.addEventListener('click', (event) => {
      const target = event.target instanceof Element ? event.target : null;
      if (!target) return;

      const button = target.closest('[data-delete-master-kind]');
      if (!(button instanceof HTMLButtonElement)) {
        const token = target.closest('[data-master-token]');
        if (!(token instanceof HTMLElement)) return;

        const willOpen = !token.classList.contains('is-remove-open');
        closeMasterRemoveTokens(token);
        token.classList.toggle('is-remove-open', willOpen);
        token.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        return;
      }

      const kind = button.dataset.deleteMasterKind || '';
      if (!['flavor', 'product'].includes(kind)) return;

      const itemName = button.dataset.deleteMasterItemName || 'this item';
      const brandName = button.dataset.deleteMasterBrandName || 'this brand';
      closeMasterRemoveTokens();
      openDeleteModal({
        action: kind === 'flavor' ? 'delete_flavor' : 'delete_product',
        brand_id: button.dataset.deleteMasterBrandId || '',
        item_id: button.dataset.deleteMasterItemId || '',
        summary: `Remove ${kind} ${itemName} from ${brandName}. This only works when it is not used by live SKUs or SKU requests.`
      });
    });

    list?.addEventListener('keydown', (event) => {
      if (!['Enter', ' '].includes(event.key)) return;
      const token = event.target instanceof Element ? event.target.closest('[data-master-token]') : null;
      if (!(token instanceof HTMLElement)) return;

      event.preventDefault();
      const willOpen = !token.classList.contains('is-remove-open');
      closeMasterRemoveTokens(token);
      token.classList.toggle('is-remove-open', willOpen);
      token.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });
  });

  cogsForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!(cogsForm instanceof HTMLFormElement)) return;
    setError(cogsError, '');

    try {
      const formData = new window.FormData(cogsForm);
      const skus = selectedCogsBatchSkus();
      if (!skus.length) {
        setError(cogsError, 'Select at least one SKU to update.');
        return;
      }
      const changeMode = String(formData.get('change_mode') || 'quarterly');
      const retroConfirm = cogsForm.querySelector('[data-cogs-retro-confirm]');
      if (changeMode === 'retroactive' && (!(retroConfirm instanceof HTMLInputElement) || !retroConfirm.checked)) {
        setError(cogsError, 'Confirm that you understand the historical impact before applying a hard set.');
        return;
      }
      const submit = cogsForm.querySelector('[data-cogs-submit]');
      if (submit instanceof HTMLButtonElement) {
        submit.disabled = true;
        submit.dataset.saving = '1';
        submit.textContent = changeMode === 'retroactive' ? 'Applying hard set…' : 'Scheduling COGS…';
      }
      await postAction({
        action: 'change_cogs',
        sku: formData.get('sku'),
        skus,
        new_price: formData.get('new_price'),
        change_mode: changeMode
      });
      closeCogsModal();
      showCopyMessage(
        changeMode === 'retroactive'
          ? 'Retroactive hard set applied.'
          : `COGS scheduled for ${state.database.meta?.next_quarter_label || 'the next quarter'}.`,
        false,
        'center'
      );
    } catch (error) {
      setError(cogsError, error instanceof Error ? error.message : 'Unable to change COGS.');
      const submit = cogsForm.querySelector('[data-cogs-submit]');
      if (submit instanceof HTMLButtonElement) delete submit.dataset.saving;
      updateCogsReview();
    }
  });

  salePriceForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!(salePriceForm instanceof HTMLFormElement)) return;
    setError(salePriceError, '');

    try {
      const formData = new window.FormData(salePriceForm);
      await postAction({
        action: 'change_sale_price',
        sku: formData.get('sku'),
        sale_price: formData.get('sale_price')
      });
      closeSalePriceModal();
    } catch (error) {
      setError(salePriceError, error instanceof Error ? error.message : 'Unable to change sale price.');
    }
  });

  productNameForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!(productNameForm instanceof HTMLFormElement)) return;
    setError(productNameError, '');

    try {
      const formData = new window.FormData(productNameForm);
      await postAction({
        action: 'change_product_name',
        sku: formData.get('sku'),
        product_name: formData.get('product_name')
      });
      closeProductNameModal();
    } catch (error) {
      setError(productNameError, error instanceof Error ? error.message : 'Unable to change Product Name.');
    }
  });

  astraForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!(astraForm instanceof HTMLFormElement)) return;
    setError(astraError, '');

    try {
      const formData = new window.FormData(astraForm);
      await postAction({
        action: 'change_astra',
        sku: formData.get('sku'),
        astra: formData.get('astra')
      });
      closeAstraModal();
    } catch (error) {
      setError(astraError, error instanceof Error ? error.message : 'Unable to change ASTRA.');
    }
  });

  shippingForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!(shippingForm instanceof HTMLFormElement)) return;
    setError(shippingError, '');

    try {
      const formData = new window.FormData(shippingForm);
      await postAction({
        action: 'change_shipping_profile',
        sku: formData.get('sku'),
        astra_weight_grams: formData.get('astra_weight_grams'),
        package_length_cm: formData.get('package_length_cm'),
        package_width_cm: formData.get('package_width_cm'),
        package_height_cm: formData.get('package_height_cm')
      });
      closeShippingModal();
    } catch (error) {
      setError(shippingError, error instanceof Error ? error.message : 'Unable to change shipping profile.');
    }
  });
  shippingForm?.elements.astra_weight_grams?.addEventListener('input', syncShippingWeightPreview);

  inventoryForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!(inventoryForm instanceof HTMLFormElement)) return;
    setError(inventoryError, '');

    try {
      const formData = new window.FormData(inventoryForm);
      await postAction({
        action: 'change_inventory',
        sku: formData.get('sku'),
        inventory_action: formData.get('inventory_action'),
        new_stock: formData.get('new_stock'),
        quantity_to_add: formData.get('quantity_to_add'),
        quantity_to_subtract: formData.get('quantity_to_subtract'),
        po_number: String(formData.get('po_number') || '').toUpperCase()
      });
      closeInventoryModal();
    } catch (error) {
      setError(inventoryError, error instanceof Error ? error.message : 'Unable to change inventory.');
    }
  });

  deleteForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!(deleteForm instanceof HTMLFormElement) || !state.pendingDelete) return;
    setError(deleteError, '');

    try {
      const formData = new window.FormData(deleteForm);
      const wasSkuHide = state.pendingDelete.action === 'delete_sku';
      await postAction({
        ...state.pendingDelete,
        password: formData.get('password')
      });
      closeDeleteModal();
      showCopyMessage(wasSkuHide ? 'SKU hidden. Restore it from Hidden.' : 'Removed from the SKU database.', false, 'center');
    } catch (error) {
      setError(deleteError, error instanceof Error ? error.message : 'Unable to remove item.');
    }
  });

  approvalForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!(approvalForm instanceof HTMLFormElement)) return;
    setError(approvalError, '');

    try {
      const formData = new window.FormData(approvalForm);
      await postAction({
        action: 'approve_request',
        request_id: formData.get('request_id'),
        tag: String(formData.get('tag') || '').toUpperCase().replace(/\s+/g, '_'),
        starting_stock: formData.get('starting_stock'),
        stock_trigger: formData.get('stock_trigger'),
        astra: formData.get('astra'),
        astra_weight_grams: formData.get('astra_weight_grams'),
        package_length_cm: formData.get('package_length_cm'),
        package_width_cm: formData.get('package_width_cm'),
        package_height_cm: formData.get('package_height_cm'),
        cogs: formData.get('cogs'),
        sale_price: formData.get('sale_price'),
        decision_notes: formData.get('decision_notes')
      });
      closeApprovalModal();
    } catch (error) {
      setError(approvalError, error instanceof Error ? error.message : 'Unable to approve request.');
    }
  });

  document.querySelectorAll('[data-close-cogs-modal]').forEach((button) => {
    button.addEventListener('click', closeCogsModal);
  });

  cogsForm?.querySelectorAll('[name="change_mode"]').forEach((input) => {
    input.addEventListener('change', () => {
      const retroConfirm = cogsForm.querySelector('[data-cogs-retro-confirm]');
      if (retroConfirm instanceof HTMLInputElement) retroConfirm.checked = false;
      syncCogsFields();
    });
  });

  document.querySelectorAll('[data-close-sale-price-modal]').forEach((button) => {
    button.addEventListener('click', closeSalePriceModal);
  });

  document.querySelectorAll('[data-close-product-name-modal]').forEach((button) => {
    button.addEventListener('click', closeProductNameModal);
  });

  document.querySelectorAll('[data-close-astra-modal]').forEach((button) => {
    button.addEventListener('click', closeAstraModal);
  });

  document.querySelectorAll('[data-close-shipping-modal]').forEach((button) => {
    button.addEventListener('click', closeShippingModal);
  });

  document.querySelectorAll('[data-close-inventory-modal]').forEach((button) => {
    button.addEventListener('click', closeInventoryModal);
  });

  document.querySelectorAll('[data-close-approval-modal]').forEach((button) => {
    button.addEventListener('click', closeApprovalModal);
  });

  document.querySelectorAll('[data-close-delete-modal]').forEach((button) => {
    button.addEventListener('click', closeDeleteModal);
  });

  barcodeStyleList?.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target.closest('[data-barcode-style]') : null;
    if (!(target instanceof HTMLButtonElement)) return;
    selectBarcodeStyle(target.dataset.barcodeStyle || 'standard');
  });

  barcodeDownloadButton?.addEventListener('click', () => {
    const sku = state.activeBarcodeSku;
    if (!sku) return;
    try {
      const ean13 = downloadBarcode(sku, state.selectedBarcodeStyle);
      closeBarcodeModal();
      showCopyMessage(`EAN-13 ${ean13} downloaded for SKU ${sku}.`, false, 'center');
    } catch (error) {
      showCopyMessage(error instanceof Error ? error.message : 'Unable to download barcode.', true, 'center');
    }
  });

  document.querySelectorAll('[data-close-barcode-modal]').forEach((button) => {
    button.addEventListener('click', closeBarcodeModal);
  });

  document.querySelector('[data-branch-tier-open]')?.addEventListener('click', openBranchTierModal);

  document.querySelectorAll('[data-close-branch-tier-modal]').forEach((button) => {
    button.addEventListener('click', closeBranchTierModal);
  });

  if (branchTierModal && !branchTierModal.hidden && branchTierKeyInput instanceof HTMLInputElement) {
    window.setTimeout(() => branchTierKeyInput.focus(), 0);
  }

  document.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Node)) return;
    if (!tableBody?.contains(target)) {
      closeSkuRowMenus();
    }
    if (!flavorList?.contains(target) && !productList?.contains(target)) {
      closeMasterRemoveTokens();
    }
  });

  const renderFirstPage = () => {
    state.page = 0;
    renderTable();
  };
  searchInput?.addEventListener('input', renderFirstPage);
  filterBrand?.addEventListener('change', () => {
    if (filterFlavor) filterFlavor.value = '';
    if (filterProduct) filterProduct.value = '';
    renderFilters();
    renderFirstPage();
  });
  [filterUnit, filterFlavor, filterProduct].forEach((node) => {
    node?.addEventListener('change', renderFirstPage);
  });
  pagerPrev?.addEventListener('click', () => {
    state.page -= 1;
    renderTable();
  });
  pagerNext?.addEventListener('click', () => {
    state.page += 1;
    renderTable();
  });
  approvedLivePdfButton?.addEventListener('click', downloadApprovedLivePdf);

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && cogsModal instanceof HTMLElement && !cogsModal.hidden) {
      closeCogsModal();
    }
  });

  // Section tabs: Catalog, Mapping requests (Approvals for Branch) and Mappings.
  const skuTabs = Array.from(document.querySelectorAll('[data-sku-tab]'));
  const catalogTools = document.querySelector('[data-sku-catalog-tools]');
  const selectSkuTab = (name, focus = false) => {
    skuTabs.forEach((tab) => {
      const selected = tab.dataset.skuTab === name;
      tab.setAttribute('aria-selected', selected ? 'true' : 'false');
      tab.tabIndex = selected ? 0 : -1;
      if (selected && focus) tab.focus();
    });
    document.querySelectorAll('[data-sku-panel]').forEach((panel) => {
      panel.hidden = panel.dataset.skuPanel !== name;
    });
    if (catalogTools) catalogTools.hidden = name !== 'catalog';
    closeSkuRowMenus();
  };
  skuTabs.forEach((tab, index) => {
    tab.addEventListener('click', () => selectSkuTab(tab.dataset.skuTab || 'catalog'));
    tab.addEventListener('keydown', (event) => {
      if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
      event.preventDefault();
      const next = event.key === 'Home' ? 0 : event.key === 'End' ? skuTabs.length - 1
        : (index + (event.key === 'ArrowRight' ? 1 : -1) + skuTabs.length) % skuTabs.length;
      selectSkuTab(skuTabs[next].dataset.skuTab || 'catalog', true);
    });
  });

  // Inventory change type: the segmented control drives the original select.
  inventoryForm?.querySelectorAll('[data-inventory-mode]').forEach((button) => {
    button.addEventListener('click', () => {
      if (!(inventoryAction instanceof HTMLSelectElement)) return;
      inventoryAction.value = button.dataset.inventoryMode || 'set_total';
      inventoryAction.dispatchEvent(new Event('change', { bubbles: true }));
      if (inventoryAction.value === 'set_total' && inventoryForm.elements.new_stock && !inventoryForm.elements.new_stock.value) {
        inventoryForm.elements.new_stock.value = String(inventoryForm.elements.base_stock_display?.value || '');
        updateInventoryAfter();
      }
      const wrap = inventoryForm.querySelector('.pp-inventory-qty:not([hidden]) input');
      if (wrap instanceof HTMLInputElement) wrap.focus();
    });
  });
  inventoryForm?.addEventListener('input', updateInventoryAfter);

  // Arrow keys move the choice inside the dialog radio groups.
  document.querySelectorAll('.pp-dialog [role="radiogroup"]').forEach((group) => {
    group.addEventListener('keydown', (event) => {
      if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) return;
      const radios = Array.from(group.querySelectorAll('[role="radio"]'));
      const current = radios.indexOf(document.activeElement);
      if (current < 0) return;
      event.preventDefault();
      const next = radios[(current + (['ArrowRight', 'ArrowDown'].includes(event.key) ? 1 : -1) + radios.length) % radios.length];
      next.click();
      next.focus();
    });
  });

  applyForm?.addEventListener('focusout', (event) => {
    const input = event.target instanceof HTMLInputElement && event.target.matches('[data-rupiah-input]') ? event.target : null;
    const amount = input ? parseRupiahField(input.value) : null;
    if (input && amount) input.value = formatRupiahInput(amount);
  });
  document.querySelector('[data-sku-create-view]')?.addEventListener('input', () => renderCreateSummary());
  document.querySelector('[data-sku-create-view]')?.addEventListener('change', () => renderCreateSummary());

  // Escape closes the open dialog or row menu.
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    const openMenu = document.querySelector('[data-sku-row-menu-panel]:not([hidden])');
    if (openMenu) {
      const trigger = openMenu.closest('[data-sku-row-menu]')?.querySelector('[data-sku-row-menu-trigger]');
      closeSkuRowMenus();
      if (trigger instanceof HTMLElement) trigger.focus();
      return;
    }
    const modal = Array.from(document.querySelectorAll('.admin-modal-shell:not([hidden])')).pop();
    if (!modal || modal === cogsModal) return;
    modal.querySelector('[data-close-barcode-modal], [data-close-sale-price-modal], [data-close-product-name-modal], [data-close-astra-modal], [data-close-shipping-modal], [data-close-inventory-modal], [data-close-delete-modal], [data-close-approval-modal], [data-close-branch-tier-modal]')?.click();
  });

  syncCogsFields();
  syncInventoryFields();
  applyTheme(readStoredTheme() || 'dark');

  loadDatabase().catch((error) => {
    const message = error instanceof Error ? error.message : 'Unable to load the SKU database.';
    if (tableBody) tableBody.innerHTML = `<tr><td colspan="13" class="pp-table-empty is-error"><strong>The SKU database could not be loaded</strong><span>${escapeHtml(message)} Refresh the page to try again.</span></td></tr>`;
    renderPager(0, 0);
    ['[data-sku-count]', '[data-sku-kpi-low]', '[data-sku-kpi-ship]', '[data-sku-kpi-value]'].forEach((selector) => setText(selector, '—'));
    setText('[data-sku-kpi-brands]', 'Not loaded');
    setError(setupError, message);
    setError(applyError, message);
    setError(requestError, message);
  });
});
