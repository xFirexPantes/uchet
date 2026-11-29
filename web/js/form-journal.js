/**
 * Журнал открытия форм: Form_Close в Access — CommonStartSP6(15, "dbo.usp_WasOpenForm", Me.Name, 0, , , 255).
 *
 * Имя формы и адрес приёмника лежат в <head> (views/layouts/_journal.php); их подкладывает
 * BaseController, когда экран открыт как страница. Страницу закрывают вкладкой или переходом,
 * поэтому запрос уходит через sendBeacon — браузер доносит его даже при выгрузке страницы.
 */
(function () {
    const form = document.querySelector('meta[name="access-form"]')?.content || '';
    const url = document.querySelector('meta[name="form-close-url"]')?.content || '';
    if (!form || !url || typeof navigator.sendBeacon !== 'function') return;

    let sent = false;
    const close = () => {
        if (sent) return;
        sent = true;
        const fd = new FormData();
        const cp = document.querySelector('meta[name="csrf-param"]')?.content;
        if (cp) fd.append(cp, document.querySelector('meta[name="csrf-token"]')?.content || '');
        fd.append('form', form);
        navigator.sendBeacon(url, fd);
    };

    window.addEventListener('pagehide', close);
    window.addEventListener('beforeunload', close);
})();
