BX.ready(() => {
    // 	Задание №2
    const cell = 'td[data-column-id="UF_CRM_4_PRIORITY"]';
    const item = '.main-kanban-item[data-id]';
    if (location.pathname.includes('/details/') && !document.querySelector(`${cell}, ${item}`)) {
        return;
    }

    const colors = new Map([
        ['Обычный', 'normal'],
        ['Срочный', 'urgent'],
        ['Сверхсрочный', 'critical'],
    ]);

    function paint(node, color) {
        if (color) {
            node.dataset.tmcPriority = color;
        } else {
            delete node.dataset.tmcPriority;
        }
    }

    function paintCell(td) {
        paint(td, colors.get(td.textContent.trim()));
    }

    function paintList() {
        document.querySelectorAll(cell).forEach(paintCell);
    }

    const pending = new Set();
    const versions = new WeakMap();
    let timer;

    function queue(card) {
        if (!card || !/^\d+$/.test(card.dataset.id)) {
            return;
        }

        versions.set(card, (versions.get(card) ?? 0) + 1);
        pending.add(card);
        if (!timer) {
            timer = setTimeout(flush, 80);
        }
    }

    function flush() {
        timer = null;
        const cards = [...pending].filter(card => card.isConnected);
        pending.clear();

        for (let i = 0; i < cards.length; i += 100) {
            const batch = cards.slice(i, i + 100).map(card => ({
                card, id: card.dataset.id, version: versions.get(card),
            }));
            load(batch);
        }
    }

    async function load(batch) {
        try {
            const response = await BX.ajax.runComponentAction('tmc:request.priority', 'colors', {
                mode: 'class',
                method: 'POST',
                data: { ids: batch.map(entry => entry.id) },
            });
            const result = response.data.colors;
            if (!result) {
                throw new Error('Нет данных о приоритетах');
            }

            for (const { card, id, version } of batch) {
                if (card.isConnected && card.dataset.id === id && versions.get(card) === version) {
                    paint(card, result[id]);
                }
            }
        } catch {
            console.warn('[tmc.priority] Не удалось обновить цвета канбана.');
        }
    }

    function refresh() {
        paintList();
        document.querySelectorAll(item).forEach(queue);
    }

    BX.addCustomEvent('Grid::updated', paintList);
    BX.addCustomEvent('SidePanel.Slider:onCloseComplete', refresh);

    const observer = new MutationObserver(records => {
        for (const record of records) {
            const target = record.type === 'characterData' ? record.target.parentElement : record.target;
            if (!target) {
                continue;
            }
            const td = target.closest(cell);
            if (td) {
                paintCell(td);
            }

            if (target.closest('.crm-kanban-item-fields') || record.attributeName === 'data-id') {
                queue(target.closest(item));
            }
            for (const node of record.addedNodes) {
                if (node.nodeType !== 1) {
                    continue;
                }

                if (node.matches(cell)) {
                    paintCell(node);
                }
                node.querySelectorAll(cell).forEach(paintCell);

                if (node.matches(`${item}, .crm-kanban-item, .main-kanban-item-wrapper, .crm-kanban-item-fields`)) {
                    queue(node.closest(item));
                }
                node.querySelectorAll(item).forEach(queue);
            }
        }
    });

    const root = document.querySelector('#workarea-content') ?? document.body;
    observer.observe(root, {
        childList: true,
        subtree: true,
        characterData: true,
        attributeFilter: ['data-id'],
    });
    refresh();
});
