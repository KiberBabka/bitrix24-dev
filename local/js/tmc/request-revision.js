BX.ready(() => {
    // 	Задание №1
    let button = document.querySelector('[data-tmc-revision]');

    if (button?.dataset.tmcBound === 'yes') {
        return;
    }

    if (!button) {
        const item = document.querySelector('meta[name="tmc-revision"]');
        const menu = document.querySelector('.ui-toolbar-right-buttons, #pagetitle-menu');
        if (!item || !menu) {
            return;
        }

        button = document.createElement('button');
        button.type = 'button';
        button.className = 'ui-btn ui-btn-success';
        button.textContent = 'На доработку';
        button.dataset.tmcRevision = item.content;
        menu.prepend(button);
    } else {
        button.parentElement.prepend(button);
    }

    button.dataset.tmcBound = 'yes';

    const fail = (message) => {
        button.disabled = false;
        button.classList.remove('ui-btn-wait');
        window.alert(message);
    };

    button.addEventListener('click', (event) => {
        event.preventDefault();
        if (button.disabled) {
            return;
        }

        button.disabled = true;
        button.classList.add('ui-btn-wait');

        BX.ajax.runComponentAction('tmc:request.revision', 'returnToStart', {
            mode: 'class',
            method: 'POST',
            data: { itemId: button.dataset.tmcRevision },
        }).then(
            ({ data }) => {
                if (!data.started) {
                    fail(data.message);
                    return;
                }

                if (!data.confirmed) {
                    window.alert('БП запущен, но переход на стадию «Начало» пока не подтверждён.');
                }

                window.location.reload();
            },
            () => fail('Не удалось получить результат. Обнови карточку и проверь стадию.')
        );
    });
});
