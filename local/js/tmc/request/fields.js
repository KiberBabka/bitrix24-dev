BX.ready(() => {
    // 	Задание №2
    const prefix = 'UF_CRM_4_';
    const vasilek = '30';
    const construction = '31';
    const row = (name) => document.querySelector(
        `.ui-entity-editor-content-block[data-cid="${prefix}${name}"]`
    );

    function read(name, model) {
        const code = prefix + name;
        const input = row(name)?.querySelector(`select[name="${code}"], input[type="text"][name="${code}"]`);
        if (input) {
            return input.value.trim();
        }

        const field = model?.getField(code);
        const value = typeof field === 'object' ? field?.VALUE : field;
        return String(value ?? '').trim();
    }

    function update() {
        const date = row('DELIVERY_DATE');
        const phone = row('PHONE');
        if (!date && !phone) {
            return;
        }

        const editor = BX.Crm?.EntityEditor?.getDefault?.()
            ?? Object.values(BX.Crm?.EntityEditor?.items ?? {}).find(item => item?.getModel)
            ?? BX.UI?.EntityEditor?.getDefault?.();
        const model = editor?.getModel();
        const showDate = read('ORGANIZATION', model) === vasilek
            && read('REQUEST_TYPE', model) === construction;

        date?.classList.toggle('tmc-field-hidden', !showDate);
        phone?.classList.toggle('tmc-field-hidden', read('INITIATOR', model) === '');
    }

    const field = '.ui-entity-editor-content-block[data-cid^="UF_CRM_4_"]';
    if (!location.pathname.includes('/details/') && !document.querySelector(field)) {
        return;
    }

    let frame = 0;
    function schedule() {
        if (!frame) {
            frame = requestAnimationFrame(() => {
                frame = 0;
                update();
            });
        }
    }

    const sources = ['ORGANIZATION', 'REQUEST_TYPE', 'INITIATOR'].map(name => prefix + name);
    function onInput(event) {
        if (sources.includes(event.target.name)) {
            schedule();
        }
    }

    document.addEventListener('input', onInput, true);
    document.addEventListener('change', onInput, true);
    BX.addCustomEvent('BX.Crm.EntityEditor:onInit', schedule);

    const observer = new MutationObserver(records => {
        for (const record of records) {
            if (record.target.closest(field) || [...record.addedNodes].some(
                node => node.nodeType === 1 && (node.matches(field) || node.querySelector(field))
            )) {
                schedule();
                break;
            }
        }
    });

    const root = document.querySelector('#workarea-content') ?? document.body;
    observer.observe(root, { childList: true, subtree: true });
    update();
    schedule();
});
