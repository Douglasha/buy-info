(() => {
  const dashboard = document.querySelector('.buyinfo-dashboard');
  if (!dashboard) return;

  const ajaxUrl = dashboard.dataset.ajaxUrl || '../ajax/purchase.php';
  let csrfToken = dashboard.dataset.csrfToken || '';
  const canEdit = dashboard.dataset.canEdit === '1';

  const searchInput = document.querySelector('#buyinfo-search');
  const table = document.querySelector('#buyinfo-table');
  const counter = document.querySelector('#buyinfo-visible-count');
  const emptySearch = document.querySelector('#buyinfo-no-search');
  const filterForm = document.querySelector('#buyinfo-filters');

  const drawer = document.querySelector('#buyinfo-drawer');
  const backdrop = document.querySelector('#buyinfo-drawer-backdrop');
  const drawerTitle = document.querySelector('#buyinfo-drawer-title');
  const drawerSubtitle = document.querySelector('#buyinfo-drawer-subtitle');
  const drawerBody = document.querySelector('#buyinfo-drawer-body');
  const drawerAlert = document.querySelector('#buyinfo-drawer-alert');
  const drawerForm = document.querySelector('#buyinfo-drawer-form');
  const saveBtn = document.querySelector('#buyinfo-drawer-save');
  const finalizeBtn = document.querySelector('#buyinfo-drawer-finalize');
  const reopenBtn = document.querySelector('#buyinfo-drawer-reopen');
  const closeBtn = document.querySelector('#buyinfo-drawer-close');
  const cancelBtn = document.querySelector('#buyinfo-drawer-cancel');
  const toastContainer = document.querySelector('#buyinfo-toast-container');

  let activeTicketId = null;
  let activeIsFinalized = false;

  const sizeDashboard = () => {
    if (window.matchMedia('(min-width: 768px) and (min-height: 700px)').matches) {
      const top = dashboard.getBoundingClientRect().top;
      dashboard.style.height = `${Math.max(520, window.innerHeight - top - 8)}px`;
    } else {
      dashboard.style.height = '';
    }
  };
  sizeDashboard();
  window.addEventListener('resize', sizeDashboard, { passive: true });

  // Sincronização entre competência e datas específicas
  if (filterForm) {
    const competence = filterForm.querySelector('[name="competencia"]');
    const start = filterForm.querySelector('[name="data_inicio"]');
    const end = filterForm.querySelector('[name="data_fim"]');
    const appStart = filterForm.querySelector('[name="data_aprovacao_inicio"]');
    const appEnd = filterForm.querySelector('[name="data_aprovacao_fim"]');

    const onDateInput = (e) => {
      const hasSpecificDate = Boolean(start?.value || end?.value || appStart?.value || appEnd?.value);
      if (hasSpecificDate && competence && e?.target !== competence) {
        competence.value = '';
      }
    };

    [start, end, appStart, appEnd].forEach((el) => {
      el?.addEventListener('input', onDateInput);
      el?.addEventListener('change', onDateInput);
    });

    competence?.addEventListener('change', () => {
      if (competence.value) {
        if (start) start.value = '';
        if (end) end.value = '';
        if (appStart) appStart.value = '';
        if (appEnd) appEnd.value = '';
      }
    });
  }

  // Busca rápida local na tabela
  const normalize = (value) => String(value || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase();

  const applyQuickSearch = () => {
    if (!table) return;
    const rows = [...table.querySelectorAll('tbody .buyinfo-row')];
    const needle = normalize(searchInput?.value.trim() || '');
    let visible = 0;
    rows.forEach((row) => {
      const show = needle === '' || normalize(row.textContent || '').includes(needle);
      row.hidden = !show;
      if (show) visible += 1;
    });
    if (counter) counter.textContent = String(visible);
    if (emptySearch) emptySearch.hidden = visible > 0 || rows.length === 0;
  };
  searchInput?.addEventListener('input', applyQuickSearch);

  // Utilitários de formatação
  const formatBRL = (val) => Number(val).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

  const formatDateBR = (isoDate) => {
    if (!isoDate) return '—';
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(isoDate).trim());
    if (!match) return String(isoDate);
    return `${match[3]}/${match[2]}/${match[1]}`;
  };

  const parseMoney = (raw) => {
    if (raw === null || raw === undefined) return null;
    let cleaned = String(raw).replace(/[^\d,.-]/g, '').trim();
    if (!cleaned || cleaned === '-' || cleaned === '.' || cleaned === ',') return null;
    if (cleaned.includes(',') && cleaned.includes('.')) {
      if (cleaned.lastIndexOf(',') > cleaned.lastIndexOf('.')) {
        cleaned = cleaned.replace(/\./g, '').replace(',', '.');
      } else {
        cleaned = cleaned.replace(/,/g, '');
      }
    } else if (cleaned.includes(',')) {
      cleaned = cleaned.replace(',', '.');
    }
    const n = Number(cleaned);
    return Number.isFinite(n) ? n : null;
  };

  const showToast = (message, isError = false) => {
    if (!toastContainer) return;
    const toast = document.createElement('div');
    toast.className = `buyinfo-toast${isError ? ' is-error' : ''}`;
    const icon = document.createElement('i');
    icon.className = `ti ${isError ? 'ti-alert-circle text-danger' : 'ti-circle-check text-success'} fs-3`;
    const span = document.createElement('span');
    span.textContent = message;
    toast.append(icon, span);
    toastContainer.appendChild(toast);
    window.setTimeout(() => {
      toast.remove();
    }, 3600);
  };

  const showDrawerAlert = (message) => {
    if (!drawerAlert) return;
    if (!message) {
      drawerAlert.hidden = true;
      drawerAlert.innerHTML = '';
      return;
    }
    drawerAlert.hidden = false;
    drawerAlert.innerHTML = '';
    const box = document.createElement('div');
    box.className = 'alert alert-danger py-2 px-3 mb-2 small';
    box.textContent = message;
    drawerAlert.appendChild(box);
  };

  const destroySelect2In = (container) => {
    if (!container || !window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) return;
    const $ = window.jQuery;
    $(container).find('select.select2-hidden-accessible').each(function () {
      try {
        $(this).select2('destroy');
      } catch {
        // Ignora caso já tenha sido removido do DOM
      }
    });
  };

  const initSelect2In = (container, selector, dropdownParentEl) => {
    if (!container || !window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) return;
    const $ = window.jQuery;
    $(container).find(selector).each(function () {
      const $el = $(this);
      if ($el.hasClass('select2-hidden-accessible')) {
        $el.select2('destroy');
      }
      const isMultiple = Boolean($el.prop('multiple'));
      const isDisabled = Boolean($el.prop('disabled'));
      const opts = {
        width: '100%',
        placeholder: $el.data('placeholder') || 'Selecione...',
        allowClear: !isMultiple && !isDisabled,
        closeOnSelect: !isMultiple,
        minimumResultsForSearch: 0,
        language: {
          noResults: () => 'Nenhum resultado encontrado',
          searching: () => 'Pesquisando...',
        },
      };
      if (dropdownParentEl) {
        opts.dropdownParent = $(dropdownParentEl);
      }
      $el.select2(opts);
    });
  };

  // Inicializa busca nos selects de filtro do painel
  initSelect2In(filterForm, 'select.buyinfo-filter-select2', null);

  const bindDrawerFormEvents = () => {
    if (!drawerBody) return;

    initSelect2In(drawerBody, 'select.buyinfo-select2', drawer);

    const initialInput = drawerBody.querySelector('[data-buyinfo-money="initial"]');
    const negotiatedInput = drawerBody.querySelector('[data-buyinfo-money="negotiated"]');
    const economyEl = drawerBody.querySelector('[data-buyinfo-economy-display]');

    const updateEconomy = () => {
      if (!economyEl) return;
      const initVal = parseMoney(initialInput?.value);
      const negVal = parseMoney(negotiatedInput?.value);
      economyEl.classList.remove('text-success', 'text-danger', 'text-secondary');
      if (initVal === null || negVal === null) {
        economyEl.textContent = '—';
        economyEl.classList.add('text-secondary');
        return;
      }
      const diff = initVal - negVal;
      const pct = initVal > 0 ? ((diff / initVal) * 100) : null;
      economyEl.textContent = pct !== null
        ? `${formatBRL(diff)} (${pct.toFixed(1).replace('.', ',')}%)`
        : formatBRL(diff);
      economyEl.classList.add(diff >= 0 ? 'text-success' : 'text-danger');
    };

    initialInput?.addEventListener('input', updateEconomy);
    negotiatedInput?.addEventListener('input', updateEconomy);
    updateEconomy();

    drawerBody.querySelectorAll('.buyinfo-toggle-custom').forEach((btn) => {
      btn.addEventListener('click', () => {
        const wrap = drawerBody.querySelector(`[data-custom-wrap="${btn.dataset.target}"]`);
        if (!wrap) return;
        wrap.classList.toggle('d-none');
        if (!wrap.classList.contains('d-none')) {
          wrap.querySelector('input')?.focus();
        }
      });
    });
  };

  const highlightActiveRow = (ticketId) => {
    table?.querySelectorAll('tbody .buyinfo-row.is-active').forEach((r) => r.classList.remove('is-active'));
    if (ticketId) {
      const row = table?.querySelector(`tbody .buyinfo-row[data-ticket-id="${ticketId}"]`);
      row?.classList.add('is-active');
    }
  };

  const parseJsonResponse = async (response) => {
    const text = await response.text();
    try {
      return JSON.parse(text);
    } catch {
      if (response.status === 403) {
        throw new Error('Sessão ou token de segurança expirado. Recarregue a página e tente novamente.');
      }
      throw new Error('Resposta inesperada do servidor. Verifique sua sessão no GLPI.');
    }
  };

  const setDrawerActionButtons = (isFinalized, loading = false) => {
    activeIsFinalized = Boolean(isFinalized);
    if (!canEdit) return;
    if (saveBtn) {
      saveBtn.hidden = activeIsFinalized;
      saveBtn.disabled = loading;
    }
    if (finalizeBtn) {
      finalizeBtn.hidden = activeIsFinalized;
      finalizeBtn.disabled = loading;
    }
    if (reopenBtn) {
      reopenBtn.hidden = !activeIsFinalized;
      reopenBtn.disabled = loading;
    }
  };

  const setDrawerSubtitle = (statusName, completion) => {
    if (!drawerSubtitle) return;
    drawerSubtitle.innerHTML = '';
    const statusSpan = document.createElement('span');
    statusSpan.textContent = statusName || '';
    const badge = document.createElement('span');
    badge.className = `badge ${completion?.badge || 'bg-secondary-lt'}`;
    badge.textContent = completion?.label || '';
    drawerSubtitle.append(statusSpan, badge);
  };

  const openDrawer = async (ticketId) => {
    if (!drawer || !backdrop || !drawerBody) return;

    activeTicketId = Number(ticketId);
    highlightActiveRow(activeTicketId);
    showDrawerAlert('');

    if (drawerTitle) drawerTitle.textContent = `Chamado #${activeTicketId}`;
    if (drawerSubtitle) drawerSubtitle.textContent = 'Carregando...';
    drawerBody.innerHTML = '<div class="text-center py-5 text-secondary"><div class="spinner-border text-primary mb-2" role="status"></div><div>Carregando informações da compra...</div></div>';
    setDrawerActionButtons(false, true);

    backdrop.hidden = false;
    window.requestAnimationFrame(() => {
      backdrop.classList.add('is-open');
      drawer.classList.add('is-open');
      drawer.setAttribute('aria-hidden', 'false');
    });

    try {
      const response = await fetch(`${ajaxUrl}?tickets_id=${encodeURIComponent(activeTicketId)}`, {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      const data = await parseJsonResponse(response);
      if (data.csrf_token) csrfToken = data.csrf_token;

      if (!response.ok || !data.ok) {
        const msg = typeof data.error === 'string' && data.error.trim() !== ''
          ? data.error
          : (typeof data.message === 'string' && data.message.trim() !== ''
            ? data.message
            : 'Não foi possível carregar o chamado.');
        throw new Error(msg);
      }

      if (drawerTitle) {
        drawerTitle.textContent = `Chamado #${data.ticket.id} — Informações da Compra`;
      }
      setDrawerSubtitle(data.ticket.status_name, data.completion);

      drawerBody.innerHTML = data.html;
      bindDrawerFormEvents();

      setDrawerActionButtons(Boolean(data.is_finalized), false);
      if (!data.is_finalized) {
        drawerBody.querySelector('input[name="item_name"]')?.focus();
      }
    } catch (err) {
      drawerBody.innerHTML = '';
      showDrawerAlert(err.message || 'Falha ao carregar os dados do chamado.');
    }
  };

  const closeDrawer = () => {
    if (!drawer || !backdrop) return;
    destroySelect2In(drawerBody);
    drawer.classList.remove('is-open');
    drawer.setAttribute('aria-hidden', 'true');
    backdrop.classList.remove('is-open');
    highlightActiveRow(null);
    activeTicketId = null;
    window.setTimeout(() => {
      if (!drawer.classList.contains('is-open')) {
        backdrop.hidden = true;
      }
    }, 220);
  };

  const recalculateKPIs = () => {
    if (!table) return;
    const rows = [...table.querySelectorAll('tbody .buyinfo-row')];
    let count = 0;
    let pending = 0;
    let initial = 0;
    let negotiated = 0;
    let discount = 0;
    let approved = 0;

    rows.forEach((row) => {
      count += 1;
      if (row.dataset.completion === 'empty') pending += 1;
      if (row.dataset.initial !== '') initial += Number(row.dataset.initial) || 0;
      if (row.dataset.negotiated !== '') negotiated += Number(row.dataset.negotiated) || 0;
      if (row.dataset.discount !== '') discount += Number(row.dataset.discount) || 0;
      if (row.dataset.approved === '1') approved += 1;
    });

    const setKpi = (key, text) => {
      const el = dashboard.querySelector(`[data-kpi="${key}"]`);
      if (el) el.textContent = text;
    };

    setKpi('count', String(count));
    setKpi('pending', String(pending));
    setKpi('initial', formatBRL(initial));
    setKpi('negotiated', formatBRL(negotiated));
    setKpi('discount', formatBRL(discount));
    setKpi('approved', String(approved));
  };

  const updateTableRow = (ticket) => {
    if (!table || !ticket) return;
    const row = table.querySelector(`tbody .buyinfo-row[data-ticket-id="${ticket.id}"]`);
    if (!row) return;

    const p = ticket.purchase || {};
    const c = ticket.completion || { code: 'empty', label: 'Pendente', badge: 'bg-yellow-lt' };

    row.dataset.completion = c.code;
    row.dataset.initial = p.initial_value !== null && p.initial_value !== undefined ? String(p.initial_value) : '';
    row.dataset.negotiated = p.negotiated_value !== null && p.negotiated_value !== undefined ? String(p.negotiated_value) : '';
    row.dataset.discount = p.discount_value !== null && p.discount_value !== undefined ? String(p.discount_value) : '';
    row.dataset.approved = p.approval_date ? '1' : '0';

    const setText = (col, value) => {
      const cell = row.querySelector(`[data-col="${col}"]`);
      if (cell) cell.textContent = value || '—';
    };

    const compCell = row.querySelector('[data-col="completion"]');
    if (compCell) {
      compCell.innerHTML = '';
      const badge = document.createElement('span');
      badge.className = `badge ${c.badge}`;
      badge.textContent = c.label;
      compCell.appendChild(badge);
    }

    const actionBtn = row.querySelector('.buyinfo-open-btn');
    if (actionBtn) {
      if (c.code === 'finalized') {
        actionBtn.className = 'btn btn-sm btn-outline-success buyinfo-open-btn';
        actionBtn.innerHTML = '<i class="ti ti-lock-check me-1"></i>Finalizado';
      } else if (canEdit) {
        actionBtn.className = `btn btn-sm ${c.code === 'empty' ? 'btn-primary' : 'btn-outline-primary'} buyinfo-open-btn`;
        actionBtn.innerHTML = `<i class="ti ${c.code === 'empty' ? 'ti-plus' : 'ti-edit'} me-1"></i>${c.code === 'empty' ? 'Preencher' : 'Editar'}`;
      }
    }

    setText('item_name', p.item_name);
    setText('tipo_label', p.tipo_label);
    setText('local_label', p.local_label);
    setText('fornecedor_label', p.fornecedor_label);

    const evalCell = row.querySelector('[data-col="evaluation_summary"]');
    if (evalCell) {
      evalCell.innerHTML = '';
      const ev = p.evaluation_summary || {};
      if (ev.badge) {
        const badge = document.createElement('span');
        badge.className = `badge ${ev.badge}`;
        badge.title = ev.tooltip || '';
        badge.textContent = ev.label || '—';
        evalCell.appendChild(badge);
      } else {
        const dash = document.createElement('span');
        dash.className = 'text-secondary';
        dash.textContent = '—';
        evalCell.appendChild(dash);
      }
    }

    setText('purchase_date', formatDateBR(p.purchase_date));
    setText('approval_date', formatDateBR(p.approval_date));
    setText('initial_value', p.initial_value !== null && p.initial_value !== undefined ? formatBRL(p.initial_value) : '—');
    setText('negotiated_value', p.negotiated_value !== null && p.negotiated_value !== undefined ? formatBRL(p.negotiated_value) : '—');

    const discCell = row.querySelector('[data-col="discount_value"]');
    if (discCell) {
      discCell.classList.remove('text-success', 'text-danger');
      if (p.discount_value !== null && p.discount_value !== undefined) {
        discCell.textContent = formatBRL(p.discount_value);
        discCell.classList.add(Number(p.discount_value) < 0 ? 'text-danger' : 'text-success');
      } else {
        discCell.textContent = '—';
        discCell.classList.add('text-success');
      }
    }

    row.classList.remove('is-saved');
    void row.offsetWidth;
    row.classList.add('is-saved');

    recalculateKPIs();
    applyQuickSearch();
  };

  // Clique nas linhas ou botões da tabela
  table?.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;

    // Permite que o link direto #ID abra o chamado normalmente
    if (target.closest('.buyinfo-ticket-link')) {
      return;
    }

    const btn = target.closest('.buyinfo-open-btn');
    if (btn) {
      event.preventDefault();
      openDrawer(btn.getAttribute('data-ticket-id'));
      return;
    }

    const row = target.closest('tbody .buyinfo-row');
    if (row) {
      openDrawer(row.getAttribute('data-ticket-id'));
    }
  });

  // Submissão AJAX do drawer (salvar, finalizar ou reabrir)
  const submitDrawerAction = async (action) => {
    if (!canEdit || !activeTicketId) return;

    if (action === 'finalize' && !window.confirm('Deseja salvar e finalizar este lançamento? Você poderá reabri-lo depois se precisar corrigir alguma informação.')) {
      return;
    }

    showDrawerAlert('');
    const targetBtn = action === 'finalize' ? finalizeBtn : (action === 'reopen' ? reopenBtn : saveBtn);
    const originalBtnHtml = targetBtn?.innerHTML || '';

    setDrawerActionButtons(activeIsFinalized, true);
    if (targetBtn) {
      const loadingLabel = action === 'reopen' ? 'Reabrindo...' : (action === 'finalize' ? 'Finalizando...' : 'Salvando...');
      targetBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status"></span>${loadingLabel}`;
    }

    try {
      const formData = action === 'reopen' ? new FormData() : new FormData(drawerForm);
      formData.set('tickets_id', String(activeTicketId));
      formData.set('buyinfo_action', action);
      formData.set('_glpi_csrf_token', csrfToken);

      const response = await fetch(ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-Glpi-Csrf-Token': csrfToken,
        },
        body: formData,
      });

      const data = await parseJsonResponse(response);
      if (data.csrf_token) csrfToken = data.csrf_token;

      if (!response.ok || !data.ok) {
        const msg = typeof data.error === 'string' && data.error.trim() !== ''
          ? data.error
          : (typeof data.message === 'string' && data.message.trim() !== ''
            ? data.message
            : 'Não foi possível processar a ação.');
        throw new Error(msg);
      }

      updateTableRow(data.ticket);
      showToast(data.message || 'Informações atualizadas com sucesso.');

      if (action === 'reopen' && data.html) {
        destroySelect2In(drawerBody);
        drawerBody.innerHTML = data.html;
        bindDrawerFormEvents();
        setDrawerSubtitle(data.ticket.status_name, data.completion);
        setDrawerActionButtons(false, false);
        drawerBody.querySelector('input[name="item_name"]')?.focus();
      } else {
        closeDrawer();
      }
    } catch (err) {
      showDrawerAlert(err.message || 'Erro ao salvar os dados.');
      setDrawerActionButtons(activeIsFinalized, false);
    } finally {
      if (targetBtn) {
        targetBtn.innerHTML = originalBtnHtml;
      }
    }
  };

  drawerForm?.addEventListener('submit', (event) => {
    event.preventDefault();
    if (!activeIsFinalized) {
      submitDrawerAction('save');
    }
  });

  finalizeBtn?.addEventListener('click', () => {
    if (!activeIsFinalized) {
      submitDrawerAction('finalize');
    }
  });

  reopenBtn?.addEventListener('click', () => {
    if (activeIsFinalized) {
      submitDrawerAction('reopen');
    }
  });

  closeBtn?.addEventListener('click', closeDrawer);
  cancelBtn?.addEventListener('click', closeDrawer);
  backdrop?.addEventListener('click', closeDrawer);
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && drawer?.classList.contains('is-open')) {
      closeDrawer();
    }
  });
})();
