BX.ready(() => {
    // 	Задание №3
    const endpoint = document.querySelector('meta[name="lead-history-url"]')?.content;
    if (!endpoint) {
        return;
    }

    const gridId = 'LEAD_INTERACTION_HISTORY';

    BX.addCustomEvent('Grid::beforeRequest', (grid, args) => {
        if (args.gridId !== gridId) {
            return;
        }

        const url = new URL(endpoint, location.origin);
        const source = new URL(args.url || endpoint, location.href);
        for (const [key, value] of source.searchParams) {
            if (key !== 'leadId' && key !== 'sessid') {
                url.searchParams.set(key, value);
            }
        }

        args.url = url.pathname + url.search;
        args.method = 'POST';
        if (args.data instanceof FormData) {
            args.data.set('sessid', BX.bitrix_sessid());
        } else {
            args.data = { ...args.data, sessid: BX.bitrix_sessid() };
        }
    });

    BX.addCustomEvent('onAjaxSuccess', (result, config) => {
        const changed = /[?&]action=crm\.timeline\.comment\.(add|create|update|delete)(?:&|$)/i;
        if (changed.test(config?.url) && result?.status !== 'error') {
            BX.Main?.gridManager?.getInstanceById(gridId)?.reload();
        }
    });
});
