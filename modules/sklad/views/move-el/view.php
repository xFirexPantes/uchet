<?php
/**
 * Перенос элемента — форма Access frmMoveEl. Открывается поверх, как acDialog (access-dialog.js),
 * из карточки элемента (режимы 0, 1, 2) и из списка «Статистики» (режим 3).
 *
 * Раскладка из SaveAsText (твипы / 15): ширина формы 10290 (686 px), область данных 2211 (147 px),
 * футер 632 (42 px); после выбора источника в режиме 0 форма вырастает под список накладных
 * (InsideHeight 5000 → 333 px). Позиции: PosDst 67,311; PosSrc 67,1076; Kol 56,1870;
 * Comm 1814,1870 (7716×615); GetElem 9581,1587; lstNakl 75,2600; «Выбранная накладная» 75,3700;
 * футер: AcceptChanges 45,30; DelMoveEl 720,30; Dep 3968,340; Who 8220,56; DT 8220,315; ClsFrm 9524,56.
 *
 * Перенесены режимы 0 (создание), 1 (просмотр), 2 (правка). Режим 3 (исполнение: набор катушек
 * и упаковок, перенос, отметка «исполнен»), письма и дата-коды — следующие шаги; пока задание
 * в этом режиме показывается только для чтения.
 *
 * @var yii\web\View $this
 * @var int $dst            элемент-приёмник
 * @var int $rgm            режим: 0 создать, 1 просмотр, 2 правка, 3 исполнение
 * @var int $srcId          выбранный источник (GetElem → fObnov), 0 — не выбран
 * @var array|null $dstRow  xp_GetPos4Move приёмника
 * @var array|null $srcRow  xp_GetPos4Move источника
 * @var array|null $task    xp_MoveElGetRS: SrcID, Kol, Who, DT, ID, Comm, Dep
 * @var array $deps         [[id, название]] — xp_MoveElGetDeps
 * @var array $nakls        xp_MoveElNakl: накладные источника (режим 0 после выбора)
 * @var string|null $error  ошибка открытия — форма закрывается
 * @var string|null $srcError
 */
use app\components\AccessFormat as F;
use app\modules\sklad\services\MoveElService;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;
use yii\web\View;

$this->title = 'Перенос элемента';
$this->registerCssFile('@web/css/access-form.css');
$this->registerCssFile('@web/css/colresize.css');
$this->registerJsFile('@web/js/access-dialog.js', ['position' => View::POS_HEAD]);

$task   = $task ?? null;
$ro     = $rgm === 1 || $rgm === 3;                       // AllowEdits = False
$id     = (int)($task['ID'] ?? 0);
$dep    = (int)($task['Dep'] ?? 1);                       // режим 0: Dep = 1
$kol    = $task['Kol'] ?? '';
$kolTxt = is_scalar($kol) && $kol !== '' ? F::value($kol) : '';
$comm   = (string)($task['Comm'] ?? '');
$srcKol = $srcRow ? (float)($srcRow['Количество'] ?? 0) : 0.0;
$showNakl = $rgm === 0 && $srcRow !== null;
$H  = $showNakl ? 312 : 190;                                // высота формы, px
$ft = $H - 42;                                              // верх футера
$depLocked = $ro || $rgm === 0 || (float)$kol <= 0;         // Dep.Locked = Not Kol > 0; в режиме 0 — True
$grid = fn(array $cfg) => $this->render('@app/views/access/_grid', $cfg);
$posGrid = fn(?array $row, string $tid) => $grid(['tid' => $tid, 'key' => 'sklad.moveEl.' . $tid,
    'rows' => $row ? [$row] : [], 'cols' => MoveElService::POS_COLS]);

$this->registerJs('window.MV = ' . Json::encode([
    'actUrl'    => Url::to(['act', 'dst' => $dst, 'rgm' => $rgm]),
    'viewUrl'   => Url::to(['view', 'dst' => $dst, 'rgm' => $rgm]),
    'fobnovUrl' => Url::to(['/zakupki/fobnov/view', 'id' => 0, 'pick' => 1]),
    'rgm' => $rgm, 'dst' => $dst, 'id' => $id, 'srcKol' => $srcKol,
    'kolOrig' => $kolTxt, 'commOrig' => $comm, 'depOrig' => $dep,
    'error' => $error, 'srcError' => $srcError,
]) . ';', View::POS_BEGIN);
?>
<div class="access-form" id="frmMoveEl" style="width:686px;height:<?= $H ?>px">
    <div class="a-lbl" style="left:4px;top:2px;width:135px;height:16px">Перенести в элемент:</div>
    <div class="dlg-sub" style="left:4px;top:21px;width:680px;height:36px"><?= $posGrid($dstRow, 'PosDst') ?></div>

    <div class="a-lbl" style="left:4px;top:53px;width:135px;height:16px">Из элемента:</div>
    <div class="dlg-sub" style="left:4px;top:72px;width:680px;height:36px"><?= $posGrid($srcRow, 'PosSrc') ?></div>

    <div class="a-lbl" style="left:4px;top:106px;width:80px;height:16px">Количество</div>
    <div class="a-lbl" style="left:122px;top:106px;width:77px;height:17px">Примечание</div>
    <div class="a-txt" style="left:4px;top:125px;width:113px;height:17px">
        <input type="text" id="Kol" value="<?= Html::encode($kolTxt) ?>"<?= $ro || !$srcRow ? ' disabled' : '' ?>
               title="Сколько перенести с элемента-источника"></div>
    <div class="a-txt" style="left:121px;top:125px;width:514px;height:41px">
        <textarea id="Comm" maxlength="255"<?= $ro ? ' readonly' : '' ?> title="Примечание к заданию"><?= Html::encode($comm) ?></textarea></div>
    <?php /* GetElem (Кнопка2): выбрать элемент-источник — открывается fObnov, выбранный элемент возвращается сюда */ ?>
    <?php if ($rgm === 0): ?>
        <button type="button" class="a-btn big" id="GetElem" title="Выбрать элемент-источник (окно «Склад»)"
                style="left:639px;top:106px;width:38px;height:38px">…</button>
    <?php endif ?>

    <?php /* FillNaklsBySrcID: список накладных источника; двойной щелчок выбирает накладную (ChkNakl = AllID) */ ?>
    <?php if ($showNakl): ?>
        <div class="dlg-sub" style="left:5px;top:173px;width:680px;height:67px"><?= $grid([
            'tid' => 'lstNakl', 'key' => 'sklad.moveEl.nakl', 'rows' => $nakls, 'cols' => MoveElService::NAKL_COLS,
            'idField' => 'AllID', 'dataFields' => ['AllID', 'НомерНакладной', 'ДатаНакладной'],
        ]) ?></div>
        <div class="a-lbl" style="left:5px;top:247px;width:117px;height:16px">Выбранная накладная</div>
        <div class="a-txt" style="left:133px;top:247px;width:181px;height:17px">
            <input type="text" id="ChkNaklTxt" readonly value="" title="Двойной щелчок по строке списка — выбрать; Delete — снять"></div>
    <?php endif ?>
    <input type="hidden" id="SrcID" value="<?= (int)($srcRow['SkladID'] ?? 0) ?>">
    <input type="hidden" id="ID" value="<?= $id ?>">
    <input type="hidden" id="ChkNakl" value="0">
    <div class="dlg-ft" style="top:<?= $ft ?>px;height:42px"></div>
    <?php /* AcceptChanges (Кнопка5): Prepare2SaveMoveEl(True) — проверки и сохранение, затем «Запись сохранена. Выйти?» */ ?>
    <?php if ($rgm === 0): ?>
        <button type="button" class="a-btn big" id="AcceptChanges" title="Сохранить задание"
                style="left:3px;top:<?= $ft + 2 ?>px;width:38px;height:38px">✓</button>
    <?php endif ?>
    <?php /* DelMoveEl (Кнопка5): «Удалить задание по переносу?» → xp_MoveElDelNew */ ?>
    <?php if ($rgm === 2): ?>
        <button type="button" class="a-btn big" id="DelMoveEl" title="Удалить задание по переносу"
                style="left:48px;top:<?= $ft + 2 ?>px;width:38px;height:38px">⌫</button>
    <?php endif ?>
    <?php if ($rgm === 3): ?>
        <div class="a-lbl" style="left:6px;top:<?= $ft + 12 ?>px;width:250px;height:16px">Набор и исполнение — на следующем шаге</div>
    <?php endif ?>
    <div class="a-lbl" style="left:265px;top:<?= $ft + 4 ?>px;width:113px;height:16px">Подразделение:</div>
    <div class="a-txt a-select" style="left:264px;top:<?= $ft + 23 ?>px;width:114px;height:17px">
        <select id="Dep" data-prev="<?= $dep ?>"<?= $depLocked ? ' disabled' : '' ?> title="Подразделение, которое выполнит перенос">
            <?php foreach ($deps as [$k, $t]): ?>
                <option value="<?= Html::encode($k) ?>"<?= (string)$k === (string)$dep ? ' selected' : '' ?>><?= Html::encode($t) ?></option>
            <?php endforeach ?>
        </select></div>
    <div class="a-txt" style="left:548px;top:<?= $ft + 4 ?>px;width:82px;height:17px">
        <input type="text" id="Who" readonly value="<?= Html::encode(F::value($task['Who'] ?? null)) ?>" title="Кто создал задание"></div>
    <div class="a-txt" style="left:548px;top:<?= $ft + 21 ?>px;width:82px;height:17px">
        <input type="text" id="DT" readonly value="<?= Html::encode(F::value($task['DT'] ?? null, 'dd\.mm\.yyyy')) ?>" title="Когда"></div>
    <?php /* ClsFrm (Кнопка2): в режиме 2 — «Сохранить изменения?»; затем закрыть форму */ ?>
    <button type="button" class="a-btn big" id="ClsFrm" title="Закрыть форму" style="left:635px;top:<?= $ft + 4 ?>px;width:38px;height:38px">✕</button>
</div>
<style>
/* Корпоративный вид окна — как в vh-dlg/_dlg.php (те же цвета, что на современном экране счетов) */
body { background:#fff !important; }
body, .access-form { --vh-blue:#40B3D8; --vh-blue-d:#2f8baa; --vh-blue-l:#eaf7fc; --vh-blue-b:#c5e7f2; --vh-ink:#1b5c72; }
.access-form { background:#fff; font:12px system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif; color:#20414d; }
.access-form .a-lbl { color:var(--vh-ink); }
.access-form .a-txt input, .access-form .a-txt textarea, .access-form .a-select select { border:1px solid var(--vh-blue-b);
    border-radius:.3rem; background:#fff; padding:0 4px; }
.access-form .a-txt input:focus, .access-form .a-txt textarea:focus, .access-form .a-select select:focus { outline:none;
    border-color:var(--vh-blue); box-shadow:0 0 0 2px rgba(64,179,216,.22); }
.access-form .a-txt input:disabled, .access-form .a-txt textarea[readonly], .access-form .a-select select:disabled { background:#fbfdfe; }
.access-form .a-btn { background:#fff; border:1px solid var(--vh-blue-b); border-radius:.35rem; color:var(--vh-ink); font-weight:600; }
.access-form .a-btn:hover:not(:disabled) { background:var(--vh-blue); border-color:var(--vh-blue); color:#fff; }
.access-form .a-btn.big { font-size:16px; }
.dlg-sub { position:absolute; overflow:auto; background:#fff; border:1px solid var(--vh-blue-b); border-radius:.35rem; }
.dlg-ft { position:absolute; left:0; right:0; background:var(--vh-blue-l); border-top:1px solid var(--vh-blue-b); }
.access-form .a-grid th { background:var(--vh-blue-l); color:var(--vh-ink); font-weight:600; border-color:var(--vh-blue-b); }
.access-form .a-grid td { border-color:#e6f2f7; color:#20414d; }
.access-form .a-grid tr.sel td { background:var(--vh-blue) !important; color:#fff !important; }
.access-form .a-grid tr:hover:not(.sel) td { background:#f6fbfd; }
</style>
<?php
$this->registerJs(<<<'JS'
/**
 * Перенос элемента (frmMoveEl), часть 1: запросы к серверу, выбор источника (GetElem → fObnov),
 * накладные источника, проверка количества (CheckKolMoveEl). Часть 2 — сохранение, удаление, подразделение.
 */
(function () {
    const M = window.MV || {};
    const T = id => document.getElementById(id);
    const cp = document.querySelector('meta[name=csrf-param]')?.content;
    const ct = document.querySelector('meta[name=csrf-token]')?.content;

    /** POST на MoveElController::actionAct с CSRF-токеном (как dlgPost в vh-dlg). */
    function post(act, data) {
        const fd = new FormData();
        fd.append('act', act);
        Object.entries(data || {}).forEach(([k, v]) => fd.append(k, v ?? ''));
        if (cp) fd.append(cp, ct || '');
        return fetch(M.actUrl, { method: 'POST', body: fd })
            .then(r => r.ok ? r.json() : r.json().catch(() => ({})).then(j => ({ ok: false, msg: j.message || ('Ошибка ' + r.status) })));
    }
    function kolVal() { const v = parseFloat(String(T('Kol').value).replace(',', '.')); return isNaN(v) ? 0 : v; }
    function depVal() { return parseInt(T('Dep').value, 10) || 0; }
    // CheckKolMoveEl: неудачная проверка возвращает прежнее количество (DepOrig = 2), иначе очищает поле
    function revertKol() { T('Kol').value = M.depOrig === 2 ? M.kolOrig : ''; }
    function dmy(s) { return /^\d{4}-\d{2}-\d{2}/.test(s || '') ? s.slice(8, 10) + '.' + s.slice(5, 7) + '.' + s.slice(0, 4) : (s || ''); }
    Object.assign(M, { post, kolVal, depVal, revertKol, T });      // для части 2

    // Ошибка открытия — MsgBox и DoCmd.Close (Form_Open / SetRs4Move)
    if (M.error) { msgBox(M.error).then(() => closeAccessDialog(false)); return; }
    if (M.srcError) msgBox(M.srcError, { icon: 'warn' });

    // GetElem_Click → fObnov (без счёта); ButEl_Click в fObnov возвращает {sklad, kol}
    T('GetElem')?.addEventListener('click', async () => {
        const r = await accessDialog(M.fobnovUrl, 1024, 660);
        if (!r || !r.value || !r.value.sklad) return;
        const res = await post('SetSrc', { src: r.value.sklad });
        if (res.msg) await msgBox(res.msg, { icon: res.ok ? 'info' : 'warn' });
        // PosSrc.RowSource = xp_GetPos4Move SrcID (выбрана первая строка); FillNaklsBySrcID — страница перечитывается
        if (res.ok) location.href = M.viewUrl + '&src=' + r.value.sklad;
    });

    // lstNakl_DblClick: ChkNakl = AllID, текст «<накладная> от <дата>» (Column(6), Column(7)); Delete снимает выбор
    T('lstNakl')?.addEventListener('dblclick', e => {
        const tr = e.target.closest('tbody tr'); if (!tr) return;
        const d = JSON.parse(tr.dataset.row || '{}');
        T('ChkNakl').value = tr.dataset.id || '';
        T('ChkNaklTxt').value = (d['НомерНакладной'] ?? '') + ' от ' + dmy(d['ДатаНакладной']);
    });
    T('ChkNaklTxt')?.addEventListener('keydown', e => {
        if (e.key !== 'Delete') return;
        e.preventDefault();
        T('ChkNakl').value = '0';
        T('ChkNaklTxt').value = '';
    });

    // Kol_AfterUpdate → CheckKolMoveEl: xp_MoveElExistKol(PosSrc, Kol); после проверки Dep разблокируется
    T('Kol')?.addEventListener('change', async () => {
        const k = kolVal();
        if (k > 0 && !(+T('SrcID').value)) { T('Kol').value = ''; await msgBox('Необходимо выбрать элемент, из которого осуществляется перенос'); return; }
        if (k <= 0) return;
        const r = await post('CheckKol', { src: +T('SrcID').value, kol: k });
        if (r.res === 1) { revertKol(); await msgBox('Нет свободного количества для переноса'); return; }
        if (r.res === 2 && !(await askYesNo('Компоненты на складе входят в резервы, осуществить перенос?', { def: 'no' }))) { revertKol(); return; }
        T('Dep').disabled = false;                           // Dep.Locked = False
    });
})();
JS, View::POS_END);
?>
<?php
$this->registerJs(<<<'JS'
/**
 * Перенос элемента (frmMoveEl), часть 2: сохранение (Prepare2SaveMoveEl / SaveMoveEl), удаление
 * (DelMoveEl_Click), подразделение (Dep_AfterUpdate), закрытие (ClsFrm_Click). Функции из части 1 — в window.MV.
 */
(function () {
    const M = window.MV || {};
    if (M.error || !M.post) return;                            // часть 1 закрыла форму (ошибка открытия)
    const T = M.T, post = M.post, kolVal = M.kolVal, depVal = M.depVal;

    /**
     * Prepare2SaveMoveEl / SaveMoveEl. checkDep — проверки кнопки ✓ (AcceptChanges): в режиме 0
     * подразделение должно быть выбрано («Измените подразделение»). withQ — «Запись сохранена. Выйти?».
     * Возвращает результат сервера или null.
     */
    async function save(withQ, checkDep) {
        const k = kolVal(), src = +T('SrcID').value;
        if (checkDep && M.rgm === 0 && depVal() === 1) { await msgBox('Измените подразделение'); return null; }
        if (k === 0) { await msgBox('Не указано количество'); return null; }
        if (M.srcKol < k) { await msgBox('У элемента-источника нет такого количества'); return null; }
        if (src === 0) { await msgBox('Не указан элемент-источник'); return null; }
        const r = await post('Save', { src, kol: k, comm: T('Comm').value, allid: +T('ChkNakl').value });
        if (r.res > 0) {
            T('ID').value = r.res;                           // Me!ID = Res
            M.kolOrig = T('Kol').value; M.commOrig = T('Comm').value; M.depOrig = depVal();   // KolOrig / CommOrig / DepOrig
            if (withQ && await askYesNo('Запись сохранена. Выйти?')) closeAccessDialog(true);
            return r;
        }
        if (r.res === -2) await msgBox('У Вас нет прав на данное действие', { icon: 'warn' });
        else if (r.res === -3) await msgBox('Данный перенос находится в процессе исполнения. Его изменение невозможно');
        else await msgBox('Не удалось сохранить запись', { icon: 'warn' });
        return null;
    }
    T('AcceptChanges')?.addEventListener('click', () => save(true, true));

    // Dep_AfterUpdate: задание ещё не создано — SaveMoveEl(Kol, False); иначе (Dep <> 3) — Prepare2SaveMoveEl(False);
    // затем xp_MoveElUpdDep (возвращает прежнее Dep); для 2 и 3 — долг приёмника и резерв 62020
    T('Dep')?.addEventListener('change', async () => {
        const prev = T('Dep').dataset.prev || String(M.depOrig);
        const d = depVal();
        if (!(await save(false, false))) { T('Dep').value = prev; return; }
        const r = await post('Dep', { id: +T('ID').value, dep: d });
        T('Dep').dataset.prev = String(d);
        if (!r.ok) { T('Dep').value = String(r.prev); T('Dep').dataset.prev = String(r.prev); if (r.msg) await msgBox(r.msg); return; }
        if (r.ask && await askYesNo('Нет долгов по элементу. Добавить его в резерв, чтобы начать перенос?')) {
            const a = await post('DepReserve', { id: +T('ID').value, prev: r.prev, dep: d });
            if (!a.ok) { T('Dep').value = String(a.prev); T('Dep').dataset.prev = String(a.prev); }
            if (a.msg) await msgBox(a.msg);
        }
    });

    // DelMoveEl_Click: «Удалить задание по переносу?» → xp_MoveElDelNew 'b'; элемент в резерве — вопрос → 'd' | 'n'
    T('DelMoveEl')?.addEventListener('click', async () => {
        if (!(await askYesNo('Удалить задание по переносу?', { def: 'no' }))) return;
        const del = mode => post('Delete', { id: +T('ID').value, mode });
        let r = await del('b');
        if (r.res === 4) r = await del(await askYesNo('Элемент содержится в резерве для переносов. Удалить элемент из этого резерва?') ? 'd' : 'n');
        if (r.res === 1) { await msgBox('Задание удалено'); closeAccessDialog(true); }
        else if (r.res === 2) await msgBox('У Вас нет прав на данное действие');
        else if (r.res === 3) await msgBox('Не найдено задание для удаления', { icon: 'warn' });
    });

    // ClsFrm_Click: режим 2 — «Сохранить изменения?» (для подразделения 2 — только если количество или примечание
    // менялись); «нет» — SaveMoveEl(-Kol) отменяет правку. Затем закрыть форму; открывший экран перечитывается.
    T('ClsFrm').addEventListener('click', async () => {
        if (M.rgm === 2) {
            const changed = kolVal() !== parseFloat(M.kolOrig) || T('Comm').value !== M.commOrig;
            if (M.depOrig !== 2 || changed) {
                if (await askYesNo('Сохранить изменения?')) await save(false, false);
                else if (kolVal() > 0) await post('Save', { src: +T('SrcID').value, kol: -kolVal(), comm: T('Comm').value, allid: +T('ChkNakl').value });
            }
        }
        closeAccessDialog(true);
    });

    // Список накладных вытянул форму (InsideHeight 5000): подгоняем высоту окна под содержимое
    if (window.frameElement) {
        const h = document.documentElement.scrollHeight;
        if (h > 0) window.frameElement.style.height = h + 'px';
    }
})();
JS, View::POS_END);
?>
