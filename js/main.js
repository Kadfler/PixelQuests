document.addEventListener('DOMContentLoaded', function () {
    // 0. Форма обратной связи в подвале
    const feedbackForm = document.getElementById('feedbackForm');
    const feedbackStatus = document.getElementById('feedbackStatus');

    if (feedbackForm && feedbackStatus && feedbackForm.dataset.pqBound !== '1') {
        feedbackForm.dataset.pqBound = '1';

        feedbackForm.addEventListener('submit', async function (e) {
            e.preventDefault();

            const submitBtn = feedbackForm.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;

            feedbackStatus.textContent = 'Отправка свитка...';
            feedbackStatus.classList.remove('is-success', 'is-error');

            try {
                const actionUrl = feedbackForm.getAttribute('action') || 'includes/feedback_handler.php';
                const response = await fetch(actionUrl, {
                    method: 'POST',
                    body: new FormData(feedbackForm),
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'fetch'
                    }
                });

                const rawText = await response.text();
                const cleanedText = rawText.replace(/^\uFEFF/, '').trim();

                let data = null;
                try {
                    data = JSON.parse(cleanedText);
                } catch (parseErr) {
                    console.error('Non-JSON feedback response:', rawText);
                    const plainSnippet = cleanedText.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 180);
                    feedbackStatus.textContent = plainSnippet
                        ? ('Ошибка ответа сервера: ' + plainSnippet)
                        : 'Ошибка чтения ответа сервера.';
                    feedbackStatus.classList.add('is-error');
                    if (typeof window.pqRefreshFeedbackCaptcha === 'function') {
                        window.pqRefreshFeedbackCaptcha('', true);
                    }
                    return;
                }

                feedbackStatus.textContent = data.message || (data.ok ? 'Свиток отправлен!' : 'Ошибка отправки.');
                feedbackStatus.classList.add(data.ok ? 'is-success' : 'is-error');

                if (data.ok) {
                    feedbackForm.reset();
                    if (typeof window.pqRefreshFeedbackCaptcha === 'function') {
                        window.pqRefreshFeedbackCaptcha(data.captcha_refresh_url || '', true);
                    }
                } else if (data.captcha_failed || !data.ok) {
                    if (typeof window.pqRefreshFeedbackCaptcha === 'function') {
                        window.pqRefreshFeedbackCaptcha(data.captcha_refresh_url || '', true);
                    }
                }
            } catch (err) {
                console.error('Feedback submit error:', err);
                feedbackStatus.textContent = 'Ошибка чтения ответа сервера.';
                feedbackStatus.classList.add('is-error');
                if (typeof window.pqRefreshFeedbackCaptcha === 'function') {
                    window.pqRefreshFeedbackCaptcha('', true);
                }
            } finally {
                if (submitBtn) submitBtn.disabled = false;
            }
        });
    }

    // 1. Прогресс-бары здоровья в профиле
    document.querySelectorAll('.save-hp-bar[data-hp-percent]').forEach((bar) => {
        const pct = Math.max(0, Math.min(100, Number(bar.getAttribute('data-hp-percent') || 0)));
        bar.style.width = pct + '%';
    });

    // 2. Выпадающая панель полного текста и формы ответа на обращение
    const fbList = document.getElementById('feedbackAccordionList');
    if (fbList) {
        fbList.addEventListener('click', function (e) {
            const toggleBtn = e.target.closest('.fb-toggle-btn');
            if (toggleBtn) {
                const panelId = toggleBtn.getAttribute('data-target-panel');
                const panel = panelId ? document.getElementById(panelId) : null;
                if (!panel) return;

                const isOpen = panel.classList.toggle('is-open');
                toggleBtn.textContent = isOpen ? 'Свернуть' : 'Показать полностью';

                if (isOpen) {
                    const textarea = panel.querySelector('textarea[name="admin_reply"]');
                    if (textarea) {
                        setTimeout(() => textarea.focus(), 40);
                    }
                }
                return;
            }

            const closeBtn = e.target.closest('.fb-close-btn');
            if (closeBtn) {
                const panelId = closeBtn.getAttribute('data-target-panel');
                const panel = panelId ? document.getElementById(panelId) : null;
                if (panel) {
                    panel.classList.remove('is-open');
                    const card = panel.closest('.fb-ticket-card');
                    const topBtn = card ? card.querySelector('.fb-toggle-btn') : null;
                    if (topBtn) topBtn.textContent = 'Показать полностью';
                }
            }
        });
    }

    // 3. Динамический список NPC при создании новой истории
    const draftNpcsContainer = document.getElementById('draftNpcsContainer');
    const addDraftNpcBtn = document.getElementById('addDraftNpcBtn');

    if (draftNpcsContainer && addDraftNpcBtn) {
        addDraftNpcBtn.addEventListener('click', function () {
            const row = document.createElement('div');
            row.className = 'row g-2 align-items-center draft-npc-row';
            row.innerHTML =
                '<div class="col-sm-6">' +
                    '<input type="text" name="draft_npc_name[]" class="form-control rpg-input py-1" placeholder="Имя NPC" maxlength="80">' +
                '</div>' +
                '<div class="col-sm-5">' +
                    '<input type="text" name="draft_npc_avatar[]" class="form-control rpg-input py-1" placeholder="Аватар (uploads/...)" maxlength="255">' +
                '</div>' +
                '<div class="col-sm-1 text-end">' +
                    '<button type="button" class="nav-pill py-1 px-2 remove-draft-npc-btn" title="Удалить">&times;</button>' +
                '</div>';
            draftNpcsContainer.appendChild(row);
        });

        draftNpcsContainer.addEventListener('click', function (e) {
            const btn = e.target.closest('.remove-draft-npc-btn');
            if (!btn) return;
            const rows = draftNpcsContainer.querySelectorAll('.draft-npc-row');
            if (rows.length > 1) {
                btn.closest('.draft-npc-row').remove();
            } else {
                const row = btn.closest('.draft-npc-row');
                row.querySelectorAll('input').forEach((inp) => { inp.value = ''; });
            }
        });
    }

    // 4. Автоподстановка героя из выпадающего списка в форму реплики
    const heroSelect = document.getElementById('heroSelect');
    const speakerInput = document.getElementById('speakerInput');
    const avatarInput = document.getElementById('avatarInput');
    const sideSelect = document.getElementById('sideSelect');

    if (heroSelect && speakerInput && avatarInput && sideSelect) {
        heroSelect.addEventListener('change', function () {
            const opt = heroSelect.options[heroSelect.selectedIndex];
            if (!opt) return;
            const spk = opt.getAttribute('data-speaker') || '';
            const avt = opt.getAttribute('data-avatar') || '';
            const sd = opt.getAttribute('data-side') || 'left';

            if (spk !== '') {
                speakerInput.value = spk;
            }
            avatarInput.value = avt;
            sideSelect.value = sd;
        });
    }

    // 5. Динамический список ответов игрока + синхронизация выпадающих списков «Куда ведёт»
    const choiceRowsContainer = document.getElementById('choiceRowsContainer');
    const addChoiceRowBtn = document.getElementById('addChoiceRowBtn');
    const sortableList = document.getElementById('sortableDialoguesList');

    function collectTargetDialogueOptions() {
        const opts = [];
        if (!sortableList) return opts;
        const cards = Array.from(sortableList.querySelectorAll('.story-repl-card'));
        cards.forEach((c, idx) => {
            const key = c.getAttribute('data-node-key') || '';
            const preview = c.getAttribute('data-preview-text') || '';
            if (key) {
                opts.push({
                    value: key,
                    text: '→ №' + (idx + 1) + ' [' + key + ']: ' + preview
                });
            }
        });
        return opts;
    }

    function bindNextSelectChange(selectEl) {
        if (!selectEl || selectEl.dataset.nextBound === '1') return;
        selectEl.dataset.nextBound = '1';
        selectEl.addEventListener('change', function () {
            selectEl.setAttribute('data-selected-next', selectEl.value);
        });
    }

    function populateNextSelect(selectEl, preserveValue = null) {
        if (!selectEl) return;
        bindNextSelectChange(selectEl);
        const currentVal = preserveValue !== null
            ? preserveValue
            : (selectEl.getAttribute('data-selected-next') || selectEl.value || '__NEXT__');
        const dynamicOpts = collectTargetDialogueOptions();

        selectEl.innerHTML = '';
        const baseItems = [
            { value: '__NEXT__', text: '→ Следующая реплика по порядку' },
            { value: 'start', text: '↺ В начало истории (start)' },
            ...dynamicOpts
        ];

        const seen = new Set();
        baseItems.forEach((item) => {
            if (seen.has(item.value)) return;
            seen.add(item.value);
            const o = document.createElement('option');
            o.value = item.value;
            o.textContent = item.text;
            if (item.value === currentVal) {
                o.selected = true;
            }
            selectEl.appendChild(o);
        });
        selectEl.setAttribute('data-selected-next', selectEl.value);
    }

    function refreshAllChoiceNextSelects() {
        if (!choiceRowsContainer) return;
        choiceRowsContainer.querySelectorAll('.choice-next-select').forEach((sel) => {
            populateNextSelect(sel);
        });
    }

    if (choiceRowsContainer && addChoiceRowBtn) {
        refreshAllChoiceNextSelects();

        addChoiceRowBtn.addEventListener('click', function () {
            const row = document.createElement('div');
            row.className = 'row g-2 align-items-center choice-branch-row';
            row.innerHTML =
                '<div class="col-sm-6">' +
                    '<input type="text" name="choice_label[]" class="form-control rpg-input py-1" placeholder="Вариант ответа игрока..." maxlength="255">' +
                '</div>' +
                '<div class="col-sm-5">' +
                    '<select name="choice_next_key[]" class="form-control rpg-input py-1 choice-next-select" data-selected-next="__NEXT__"></select>' +
                '</div>' +
                '<div class="col-sm-1 text-end">' +
                    '<button type="button" class="nav-pill py-1 px-2 remove-choice-row-btn" title="Удалить ответ">&times;</button>' +
                '</div>';
            choiceRowsContainer.appendChild(row);
            populateNextSelect(row.querySelector('.choice-next-select'), '__NEXT__');
        });

        choiceRowsContainer.addEventListener('click', function (e) {
            const btn = e.target.closest('.remove-choice-row-btn');
            if (!btn) return;
            const rows = choiceRowsContainer.querySelectorAll('.choice-branch-row');
            if (rows.length > 1) {
                btn.closest('.choice-branch-row').remove();
            } else {
                const row = btn.closest('.choice-branch-row');
                row.querySelectorAll('input').forEach((inp) => { inp.value = ''; });
                const sel = row.querySelector('.choice-next-select');
                if (sel) {
                    sel.setAttribute('data-selected-next', '__NEXT__');
                    populateNextSelect(sel, '__NEXT__');
                }
            }
        });
    }

    // 6. Перетаскивание реплик мышкой (Drag & Drop) + сохранение порядка в БД
    const reorderBadge = document.getElementById('reorderStatusBadge');

    if (sortableList) {
        const scenarioId = Number(sortableList.getAttribute('data-scenario-id') || 0);
        const csrfInput = document.querySelector('input[name="csrf_token"]');
        const csrfToken = csrfInput ? csrfInput.value : '';
        let draggedCard = null;

        function refreshStepNumbers() {
            const cards = Array.from(sortableList.querySelectorAll('.story-repl-card'));
            cards.forEach((c, idx) => {
                c.setAttribute('data-step-num', String(idx + 1));
                const numEl = c.querySelector('.story-step-num');
                if (numEl) numEl.textContent = '№' + (idx + 1);
            });
            refreshAllChoiceNextSelects();
            return cards.map((c) => Number(c.getAttribute('data-dialogue-id') || 0)).filter((id) => id > 0);
        }

        async function saveOrderToServer(orderedIds) {
            if (!scenarioId || !orderedIds.length) return;
            if (reorderBadge) reorderBadge.textContent = 'Сохранение порядка...';
            try {
                const fd = new FormData();
                fd.append('csrf_token', csrfToken);
                fd.append('action', 'reorder_dialogues');
                fd.append('scenario_id', String(scenarioId));
                fd.append('ordered_ids', orderedIds.join(','));

                const endpoint = window.location.pathname + window.location.search;
                const resp = await fetch(endpoint, {
                    method: 'POST',
                    body: fd,
                    headers: {
                        'X-Requested-With': 'fetch',
                        'Accept': 'application/json'
                    }
                });

                if (!resp.ok) {
                    throw new Error('HTTP ' + resp.status);
                }

                const data = await resp.json();
                if (reorderBadge) {
                    reorderBadge.textContent = data && data.ok
                        ? 'Порядок сохранён'
                        : 'Перетащите карточку за ⋮⋮ чтобы поменять порядок';
                }
            } catch (err) {
                console.error('Reorder save error:', err);
                if (reorderBadge) reorderBadge.textContent = 'Ошибка сохранения порядка';
            }
        }

        sortableList.addEventListener('dragstart', function (e) {
            const card = e.target.closest('.story-repl-card');
            if (!card) return;
            draggedCard = card;
            card.classList.add('is-dragging');
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', card.getAttribute('data-dialogue-id') || '');
            }
        });

        sortableList.addEventListener('dragover', function (e) {
            e.preventDefault();
            if (!draggedCard) return;
            const targetCard = e.target.closest('.story-repl-card');
            sortableList.querySelectorAll('.story-repl-card').forEach((c) => c.classList.remove('is-drag-over'));
            if (!targetCard || targetCard === draggedCard) return;

            targetCard.classList.add('is-drag-over');
            const rect = targetCard.getBoundingClientRect();
            const before = (e.clientY - rect.top) < (rect.height / 2);
            if (before) {
                sortableList.insertBefore(draggedCard, targetCard);
            } else {
                sortableList.insertBefore(draggedCard, targetCard.nextSibling);
            }
        });

        sortableList.addEventListener('dragend', function () {
            if (!draggedCard) return;
            draggedCard.classList.remove('is-dragging');
            sortableList.querySelectorAll('.story-repl-card').forEach((c) => c.classList.remove('is-drag-over'));
            draggedCard = null;
            const orderedIds = refreshStepNumbers();
            saveOrderToServer(orderedIds);
        });
    }

    // 7. Интерактивный выбор координат на карте локации
    const locSelect = document.getElementById('pinLocId');
    const pickerBox = document.getElementById('pinPickerBox');
    const pickerStage = document.getElementById('pinPickerStage');
    const pickerImg = document.getElementById('pinPickerImg');
    const pickerEmpty = document.getElementById('pinPickerEmpty');
    const existingLayer = document.getElementById('pinExistingLayer');
    const draftDot = document.getElementById('pinDraftDot');
    const inputX = document.getElementById('pinX');
    const inputY = document.getElementById('pinY');
    const coordsBadge = document.getElementById('pinCoordsBadge');

    if (locSelect && pickerBox && pickerStage && pickerImg && pickerEmpty && inputX && inputY && draftDot) {
        let locationsData = {};
        try {
            locationsData = JSON.parse(pickerBox.getAttribute('data-locations-map') || '{}');
        } catch (err) {
            console.error('Invalid locations map payload:', err);
            locationsData = {};
        }

        function setPinPosition(xPct, yPct) {
            const clampedX = Math.max(0, Math.min(100, Number(xPct) || 0));
            const clampedY = Math.max(0, Math.min(100, Number(yPct) || 0));
            const fmtX = clampedX.toFixed(2);
            const fmtY = clampedY.toFixed(2);

            inputX.value = fmtX;
            inputY.value = fmtY;
            draftDot.style.left = fmtX + '%';
            draftDot.style.top = fmtY + '%';
            if (coordsBadge) {
                coordsBadge.textContent = 'X: ' + fmtX + '% · Y: ' + fmtY + '%';
            }
        }

        function renderLocationMapPreview() {
            const locId = Number(locSelect.value || 0);
            const entry = locationsData[locId] || { map_image: '', pins: [] };

            if (existingLayer) {
                existingLayer.innerHTML = '';
                (entry.pins || []).forEach((p) => {
                    const dot = document.createElement('span');
                    dot.className = 'pin-picker-existing';
                    dot.style.left = Number(p.x || 0) + '%';
                    dot.style.top = Number(p.y || 0) + '%';
                    dot.title = p.label || '';
                    existingLayer.appendChild(dot);
                });
            }

            if (entry.map_image) {
                pickerStage.classList.remove('d-none');
                pickerEmpty.classList.add('d-none');
                pickerImg.src = entry.map_image;
            } else {
                pickerStage.classList.add('d-none');
                pickerEmpty.classList.remove('d-none');
                pickerImg.removeAttribute('src');
            }
        }

        pickerStage.addEventListener('click', function (e) {
            const rect = pickerImg.getBoundingClientRect();
            if (!rect.width || !rect.height) return;
            const relX = ((e.clientX - rect.left) / rect.width) * 100;
            const relY = ((e.clientY - rect.top) / rect.height) * 100;
            setPinPosition(relX, relY);
        });

        locSelect.addEventListener('change', renderLocationMapPreview);
        setPinPosition(inputX.value, inputY.value);
        renderLocationMapPreview();
    }
});

document.addEventListener('DOMContentLoaded', () => {
    // 1. Переключение табов в блоке с фамильяром
    const tabButtons = Array.from(document.querySelectorAll('.showcase-tabs .tab-pill[data-tab]'));
    const loreLead = document.getElementById('loreLead');
    const loreText = document.getElementById('loreText');

    if (tabButtons.length && loreLead && loreText) {
        const loreTabs = {
            story: {
                lead: 'Хроники PixelQuest — особые миры, они спят в строках, пока ты не сделаешь шаг.',
                text: 'Каждый сценарий строится из локаций, условий, предметов и реплик NPC. Игрок исследует мир и сохраняет прогресс, а Гейм-мастер собирает новые истории в визуальном редакторе без единой строчки кода.'
            },
            inventory: {
                lead: 'Каждый выбор отзывается на характеристиках и рюкзаке искателя.',
                text: 'Следи за здоровьем, золотом и опытом, находи редкие предметы и используй зелья в нужный момент — статы и инвентарь напрямую влияют на ход приключения.'
            },
            editor: {
                lead: 'Собирай ветвящиеся истории, карты и диалоги в одном месте.',
                text: 'Создавай сцены, расставляй метки на локациях, настраивай ответы игроков с переходами по узлам и меняй порядок реплик перетаскиванием.'
            }
        };

        tabButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const key = btn.getAttribute('data-tab') || '';
                const content = loreTabs[key];
                if (!content) return;

                tabButtons.forEach((b) => b.classList.remove('active'));
                btn.classList.add('active');

                loreLead.innerHTML = `<strong>${content.lead}</strong>`;
                loreText.textContent = content.text;
            });
        });
    }

    // 2. Раскрытие дополнительных пачек сценариев («Ещё» / «Свернуть список»)
    const loadMoreBtn = document.getElementById('loadMoreStoriesBtn');
    const loadMoreLabel = document.getElementById('loadMoreStoriesLabel');
    const dropdown = document.getElementById('moreScenariosDropdown');
    const counterEl = document.getElementById('moreStoriesCounter');
    const collapseBtn = document.getElementById('collapseMoreStoriesBtn');
    const batches = Array.from(document.querySelectorAll('#moreStoriesBatches .story-batch'));

    if (loadMoreBtn && dropdown && batches.length) {
        const totalExtra = Number(loadMoreBtn.getAttribute('data-remaining') || 0);
        let revealedBatches = 0;

        const updateMoreUi = () => {
            let shownCount = 0;
            batches.forEach((batch, idx) => {
                const isVisible = idx < revealedBatches;
                batch.hidden = !isVisible;
                if (isVisible) {
                    shownCount += Number(batch.getAttribute('data-batch-size') || 0);
                }
            });

            dropdown.hidden = revealedBatches === 0;

            if (counterEl) {
                counterEl.textContent = `Показано ${shownCount} из ${totalExtra}`;
            }

            const remaining = Math.max(0, totalExtra - shownCount);
            if (remaining === 0) {
                loadMoreBtn.hidden = true;
            } else {
                loadMoreBtn.hidden = false;
                const nextBatchSize = Number(batches[revealedBatches]?.getAttribute('data-batch-size') || remaining);
                if (loadMoreLabel) {
                    loadMoreLabel.textContent = `Ещё (${nextBatchSize} из ${remaining})`;
                }
            }
        };

        loadMoreBtn.addEventListener('click', () => {
            if (revealedBatches < batches.length) {
                revealedBatches += 1;
                updateMoreUi();
            }
        });

        if (collapseBtn) {
            collapseBtn.addEventListener('click', () => {
                revealedBatches = 0;
                updateMoreUi();
                const scenariosSection = document.getElementById('scenarios');
                if (scenariosSection) {
                    scenariosSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        }
    }
});