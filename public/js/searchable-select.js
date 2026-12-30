(() => {
  if (window.BuyinfoSearchableSelect) return;

  const MAX_RENDERED_ITEMS = 150;
  const instances = new Map();
  let openInstance = null;

  const normalize = (value) => String(value || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .trim();

  const matchesTokens = (textNorm, queryNorm) => {
    if (!queryNorm) return true;
    const tokens = queryNorm.split(/\s+/).filter(Boolean);
    return tokens.every((t) => textNorm.includes(t));
  };

  const closeOpen = () => {
    if (!openInstance) return;
    openInstance.close();
  };

  document.addEventListener('mousedown', (event) => {
    if (!openInstance) return;
    const target = event.target;
    if (!(target instanceof Node)) return;
    if (!openInstance.wrapper.contains(target) && !openInstance.menu.contains(target)) {
      openInstance.close();
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && openInstance) {
      event.stopPropagation();
      const trigger = openInstance.trigger;
      openInstance.close();
      trigger.focus();
    }
  }, true);

  window.addEventListener('resize', () => {
    if (openInstance) openInstance.reposition();
  }, { passive: true });

  window.addEventListener('scroll', (event) => {
    if (!openInstance) return;
    const target = event.target;
    if (target instanceof Node && openInstance.menu.contains(target)) {
      return;
    }
    openInstance.reposition();
  }, true);

  class SearchableSelect {
    constructor(select) {
      this.select = select;
      this.isMultiple = Boolean(select.multiple);
      this.isDisabled = Boolean(select.disabled);
      this.isSmall = select.classList.contains('form-select-sm');
      this.placeholder = select.dataset.placeholder || (this.isMultiple ? 'Pesquise e selecione...' : 'Selecione...');
      this.isOpen = false;
      this.activeIndex = -1;
      this.filteredOptions = [];

      this.buildDOM();
      this.syncFromSelect();
    }

    buildDOM() {
      this.select.classList.add('buyinfo-native-select-hidden');
      this.select.setAttribute('tabindex', '-1');
      this.select.setAttribute('aria-hidden', 'true');
      this.select.dataset.buyinfoEnhanced = '1';

      this.wrapper = document.createElement('div');
      this.wrapper.className = 'buyinfo-combo'
        + (this.isMultiple ? ' is-multiple' : '')
        + (this.isSmall ? ' is-sm' : '')
        + (this.isDisabled ? ' is-disabled' : '');

      this.trigger = document.createElement('div');
      this.trigger.className = 'buyinfo-combo-trigger';
      this.trigger.setAttribute('role', 'combobox');
      this.trigger.setAttribute('aria-expanded', 'false');
      this.trigger.setAttribute('tabindex', this.isDisabled ? '-1' : '0');

      this.valueArea = document.createElement('div');
      this.valueArea.className = 'buyinfo-combo-value';

      this.actionsArea = document.createElement('div');
      this.actionsArea.className = 'buyinfo-combo-actions';

      this.clearBtn = document.createElement('button');
      this.clearBtn.type = 'button';
      this.clearBtn.className = 'buyinfo-combo-clear';
      this.clearBtn.title = 'Limpar seleção';
      this.clearBtn.setAttribute('aria-label', 'Limpar seleção');
      this.clearBtn.innerHTML = '&times;';
      this.clearBtn.hidden = true;

      this.arrow = document.createElement('span');
      this.arrow.className = 'buyinfo-combo-arrow';
      this.arrow.innerHTML = '<i class="ti ti-chevron-down"></i>';

      this.actionsArea.append(this.clearBtn, this.arrow);
      this.trigger.append(this.valueArea, this.actionsArea);
      this.wrapper.appendChild(this.trigger);

      this.select.insertAdjacentElement('afterend', this.wrapper);

      // Menu flutuante anexado ao body (evita corte por overflow do drawer/card)
      this.menu = document.createElement('div');
      this.menu.className = 'buyinfo-combo-menu';
      this.menu.hidden = true;

      const searchWrap = document.createElement('div');
      searchWrap.className = 'buyinfo-combo-search-wrap';

      this.searchInput = document.createElement('input');
      this.searchInput.type = 'search';
      this.searchInput.className = 'form-control form-control-sm buyinfo-combo-search';
      this.searchInput.placeholder = this.isMultiple ? 'Pesquisar fornecedores...' : 'Pesquisar...';
      this.searchInput.autocomplete = 'off';
      searchWrap.appendChild(this.searchInput);

      this.listEl = document.createElement('div');
      this.listEl.className = 'buyinfo-combo-list';
      this.listEl.setAttribute('role', 'listbox');

      this.menu.append(searchWrap, this.listEl);

      if (this.isMultiple) {
        this.footerEl = document.createElement('div');
        this.footerEl.className = 'buyinfo-combo-footer';

        this.countLabel = document.createElement('span');
        this.countLabel.className = 'text-secondary small';

        const footerBtns = document.createElement('div');
        footerBtns.className = 'd-flex gap-2';

        this.clearAllBtn = document.createElement('button');
        this.clearAllBtn.type = 'button';
        this.clearAllBtn.className = 'btn btn-link btn-sm p-0 text-secondary';
        this.clearAllBtn.textContent = 'Limpar';

        this.doneBtn = document.createElement('button');
        this.doneBtn.type = 'button';
        this.doneBtn.className = 'btn btn-sm btn-primary py-0 px-2';
        this.doneBtn.textContent = 'Concluir';

        footerBtns.append(this.clearAllBtn, this.doneBtn);
        this.footerEl.append(this.countLabel, footerBtns);
        this.menu.appendChild(this.footerEl);

        this.clearAllBtn.addEventListener('click', () => {
          this.clearSelection();
          this.renderOptions();
        });

        this.doneBtn.addEventListener('click', () => {
          this.close();
          this.trigger.focus();
        });
      }

      document.body.appendChild(this.menu);

      // Eventos
      this.trigger.addEventListener('click', (event) => {
        if (this.isDisabled) return;
        const target = event.target;
        if (target instanceof Element && (target.closest('.buyinfo-combo-clear') || target.closest('.buyinfo-combo-tag-remove'))) {
          return;
        }
        if (this.isOpen) {
          this.close();
        } else {
          this.open();
        }
      });

      this.trigger.addEventListener('keydown', (event) => {
        if (this.isDisabled) return;
        if (event.key === 'Enter' || event.key === ' ' || event.key === 'ArrowDown') {
          event.preventDefault();
          if (!this.isOpen) this.open();
        }
      });

      this.clearBtn.addEventListener('click', (event) => {
        event.stopPropagation();
        if (this.isDisabled) return;
        this.clearSelection();
        if (this.isOpen) this.renderOptions();
      });

      this.searchInput.addEventListener('input', () => {
        this.activeIndex = -1;
        this.renderOptions();
      });

      this.searchInput.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown') {
          event.preventDefault();
          this.moveActive(1);
        } else if (event.key === 'ArrowUp') {
          event.preventDefault();
          this.moveActive(-1);
        } else if (event.key === 'Enter') {
          event.preventDefault();
          const opt = this.filteredOptions[this.activeIndex >= 0 ? this.activeIndex : 0];
          if (opt) {
            this.toggleOption(opt);
          }
        }
      });
    }

    getSelectableOptions() {
      const opts = [];
      for (const option of this.select.options) {
        if (!this.isMultiple && (option.value === '' || option.value === '0') && option.textContent.trim() === '') {
          continue;
        }
        if (!this.isMultiple && (option.value === '' || option.value === '0') && /^(selecione|todos|todas)/i.test(option.textContent.trim())) {
          continue;
        }
        opts.push(option);
      }
      return opts;
    }

    getEmptyOption() {
      for (const option of this.select.options) {
        if (option.value === '' || option.value === '0') {
          return option;
        }
      }
      return null;
    }

    syncFromSelect() {
      this.valueArea.innerHTML = '';

      if (this.isMultiple) {
        const selected = [...this.select.options].filter((o) => o.selected && o.value !== '' && o.value !== '0');
        if (selected.length === 0) {
          const ph = document.createElement('span');
          ph.className = 'buyinfo-combo-placeholder';
          ph.textContent = this.placeholder;
          this.valueArea.appendChild(ph);
          this.clearBtn.hidden = true;
        } else {
          const tagsWrap = document.createElement('div');
          tagsWrap.className = 'buyinfo-combo-tags';
          selected.forEach((opt) => {
            const label = opt.textContent.trim();
            const tag = document.createElement('span');
            tag.className = 'buyinfo-combo-tag';
            tag.title = label;

            const text = document.createElement('span');
            text.className = 'buyinfo-combo-tag-text';
            text.textContent = label;
            tag.appendChild(text);

            if (!this.isDisabled) {
              const rm = document.createElement('button');
              rm.type = 'button';
              rm.className = 'buyinfo-combo-tag-remove';
              rm.setAttribute('aria-label', `Remover ${label}`);
              rm.innerHTML = '&times;';
              rm.addEventListener('click', (e) => {
                e.stopPropagation();
                opt.selected = false;
                this.select.dispatchEvent(new Event('change', { bubbles: true }));
                this.syncFromSelect();
                if (this.isOpen) {
                  this.renderOptions();
                  this.reposition();
                }
              });
              tag.appendChild(rm);
            }

            tagsWrap.appendChild(tag);
          });
          this.valueArea.appendChild(tagsWrap);
          this.clearBtn.hidden = this.isDisabled;
        }

        if (this.countLabel) {
          this.countLabel.textContent = selected.length === 0
            ? 'Nenhum selecionado'
            : `${selected.length} selecionado(s)`;
        }
        return;
      }

      // Modo seleção simples
      const selectedOpt = this.select.options[this.select.selectedIndex] || null;
      const isEmpty = !selectedOpt || selectedOpt.value === '' || selectedOpt.value === '0';
      const label = selectedOpt ? selectedOpt.textContent.trim() : '';

      if (isEmpty) {
        const ph = document.createElement('span');
        ph.className = 'buyinfo-combo-placeholder';
        ph.textContent = label || this.placeholder;
        this.valueArea.appendChild(ph);
        this.clearBtn.hidden = true;
      } else {
        const text = document.createElement('span');
        text.className = 'buyinfo-combo-single-text';
        text.textContent = label;
        text.title = label;
        this.valueArea.appendChild(text);
        this.clearBtn.hidden = this.isDisabled || !this.getEmptyOption();
      }
    }

    clearSelection() {
      if (this.isMultiple) {
        for (const opt of this.select.options) {
          opt.selected = false;
        }
      } else {
        const emptyOpt = this.getEmptyOption();
        if (emptyOpt) {
          this.select.value = emptyOpt.value;
        } else {
          this.select.selectedIndex = -1;
        }
      }
      this.select.dispatchEvent(new Event('change', { bubbles: true }));
      this.syncFromSelect();
    }

    open() {
      if (this.isDisabled) return;
      if (openInstance && openInstance !== this) {
        openInstance.close();
      }
      openInstance = this;
      this.isOpen = true;
      this.activeIndex = -1;
      this.searchInput.value = '';
      this.wrapper.classList.add('is-open');
      this.trigger.setAttribute('aria-expanded', 'true');

      this.renderOptions();
      this.menu.hidden = false;
      this.reposition();

      window.requestAnimationFrame(() => {
        this.searchInput.focus();
      });
    }

    close() {
      if (!this.isOpen) return;
      this.isOpen = false;
      this.wrapper.classList.remove('is-open');
      this.trigger.setAttribute('aria-expanded', 'false');
      this.menu.hidden = true;
      if (openInstance === this) {
        openInstance = null;
      }
    }

    reposition() {
      if (!this.isOpen) return;
      const rect = this.trigger.getBoundingClientRect();
      const viewportH = window.innerHeight;
      const viewportW = window.innerWidth;

      const minWidth = Math.max(rect.width, this.isSmall ? 220 : rect.width);
      const width = Math.min(minWidth, viewportW - 16);
      let left = rect.left;
      if (left + width > viewportW - 8) {
        left = Math.max(8, viewportW - width - 8);
      }

      this.menu.style.width = `${width}px`;
      this.menu.style.left = `${left}px`;

      const menuHeight = Math.min(this.menu.offsetHeight || 280, 340);
      const spaceBelow = viewportH - rect.bottom - 8;
      const spaceAbove = rect.top - 8;

      if (spaceBelow < menuHeight && spaceAbove > spaceBelow) {
        this.menu.style.top = `${Math.max(8, rect.top - menuHeight - 4)}px`;
      } else {
        this.menu.style.top = `${Math.min(viewportH - menuHeight - 8, rect.bottom + 4)}px`;
      }
    }

    renderOptions() {
      const queryNorm = normalize(this.searchInput.value);
      const allOpts = this.getSelectableOptions();
      const matched = allOpts.filter((opt) => matchesTokens(normalize(opt.textContent), queryNorm));

      // Em seleção múltipla sem busca, coloca os já selecionados no topo para fácil conferência
      if (this.isMultiple && !queryNorm) {
        matched.sort((a, b) => Number(b.selected) - Number(a.selected));
      }

      this.filteredOptions = matched;
      this.listEl.innerHTML = '';

      if (matched.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'buyinfo-combo-empty';
        empty.textContent = 'Nenhum resultado encontrado';
        this.listEl.appendChild(empty);
        return;
      }

      const slice = matched.slice(0, MAX_RENDERED_ITEMS);
      slice.forEach((opt, idx) => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'buyinfo-combo-option'
          + (opt.selected ? ' is-selected' : '')
          + (idx === this.activeIndex ? ' is-active' : '');
        item.setAttribute('role', 'option');
        item.setAttribute('aria-selected', opt.selected ? 'true' : 'false');

        if (this.isMultiple) {
          const check = document.createElement('span');
          check.className = 'buyinfo-combo-check';
          check.innerHTML = opt.selected ? '<i class="ti ti-check"></i>' : '';
          item.appendChild(check);
        }

        const label = document.createElement('span');
        label.className = 'buyinfo-combo-option-text';
        label.textContent = opt.textContent.trim();
        item.appendChild(label);

        item.addEventListener('click', () => {
          this.toggleOption(opt);
        });

        this.listEl.appendChild(item);
      });

      if (matched.length > MAX_RENDERED_ITEMS) {
        const more = document.createElement('div');
        more.className = 'buyinfo-combo-hint';
        more.textContent = `Exibindo ${MAX_RENDERED_ITEMS} de ${matched.length} itens — digite para filtrar.`;
        this.listEl.appendChild(more);
      }
    }

    moveActive(delta) {
      const total = Math.min(this.filteredOptions.length, MAX_RENDERED_ITEMS);
      if (total === 0) return;
      this.activeIndex = (this.activeIndex + delta + total) % total;
      const items = this.listEl.querySelectorAll('.buyinfo-combo-option');
      items.forEach((el, i) => {
        el.classList.toggle('is-active', i === this.activeIndex);
        if (i === this.activeIndex) {
          el.scrollIntoView({ block: 'nearest' });
        }
      });
    }

    toggleOption(opt) {
      if (this.isMultiple) {
        opt.selected = !opt.selected;
        this.select.dispatchEvent(new Event('change', { bubbles: true }));
        this.syncFromSelect();
        this.renderOptions();
        this.reposition();
        this.searchInput.focus();
      } else {
        this.select.value = opt.value;
        this.select.dispatchEvent(new Event('change', { bubbles: true }));
        this.syncFromSelect();
        this.close();
        this.trigger.focus();
      }
    }

    destroy() {
      this.close();
      this.menu.remove();
      this.wrapper.remove();
      this.select.classList.remove('buyinfo-native-select-hidden');
      this.select.removeAttribute('tabindex');
      this.select.removeAttribute('aria-hidden');
      delete this.select.dataset.buyinfoEnhanced;
      instances.delete(this.select);
    }
  }

  window.BuyinfoSearchableSelect = {
    enhance(root = document) {
      if (!root) return;
      const selects = root.querySelectorAll('select[data-buyinfo-searchable]');
      selects.forEach((select) => {
        if (instances.has(select)) return;
        const inst = new SearchableSelect(select);
        instances.set(select, inst);
      });
    },
    destroy(root = document) {
      if (!root) return;
      const selects = root.querySelectorAll('select[data-buyinfo-searchable]');
      selects.forEach((select) => {
        const inst = instances.get(select);
        if (inst) inst.destroy();
      });
    },
    closeAll: closeOpen,
  };
})();
