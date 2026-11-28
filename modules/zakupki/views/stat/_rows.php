<?php
/**
 * Строки списка «Статистики».
 *
 * Рендерится и на странице (index.php), и при автообновлении по таймеру (StatController::actionRows),
 * чтобы условное форматирование жило в одном месте.
 *
 * Раскраска — fnRepaintFormStat формы frmSt. Цвета Access заданы в BGR, поэтому
 * переводятся в CSS через $css(): 16737945 → #9966ff и т. д.
 *
 * Важно: условия сравниваются с ПОЛЯМИ набора (ControlSource), а не с подписями колонок:
 * «Примечание» — это поле «ПримечаниеДолг» (Поле18 в frmMinimum), количество — «Количество».
 *
 * @var array  $rows
 * @var array  $cols   колонки из StatService::columns()
 * @var float  $bnd    граница цены (PriceBound) в валюте вида; 0 — не задана
 * @var string $empty  текст для пустого списка
 * @var string $vid    вид списка: часть правил есть только в виде 1 или только в виде b
 * @var bool   $paint  FlgPaintDolg (признак менеджера): включает раскраску долгов MakeColorDolgStat
 * @var array  $flags  ExactDate/DatePost по коду строки (StatService::dateFlags)
 */

use yii\helpers\Html;

// Цвет Access (BGR, 255 = красный) → CSS. 0 = обычный чёрный.
$css = static fn($c) => ($c = (int)$c) ? sprintf('#%02x%02x%02x', $c & 255, ($c >> 8) & 255, ($c >> 16) & 255) : '';
$bnd = (float)($bnd ?? 0);
$vid = (string)($vid ?? '');
$paint = (bool)($paint ?? false);
$flags = (array)($flags ?? []);

if (!$rows): ?>
    <tr>
        <td class="empty" colspan="<?= max(1, count($cols) + 1) ?>"><?= Html::encode($empty) ?></td>
    </tr>
<?php endif ?>
<?php foreach ($rows as $r):
    // reqSchColor: зелёный фон, когда стоит «Запрос счёта» (ConditionalFormat14 в frmMinimum)
    $rowBg = !empty($r['RequestSch']) ? '#b1ffb1' : '';
    // Код — по нему Form_Timer возвращается к текущей записи после перезапроса
    $code = isset($r['Код']) && is_scalar($r['Код']) ? (string)$r['Код'] : '';
    $sost = (int)($r['SostProblEl'] ?? 0);
    $isB  = $vid === 'b'; ?>
    <tr<?= $rowBg ? ' style="background:' . $rowBg . '"' : '' ?><?= $code !== '' ? ' data-code="' . Html::encode($code) . '"' : '' ?><?= isset($r['Элемент']) && is_scalar($r['Элемент']) ? ' data-el="' . Html::encode((string)$r['Элемент']) . '"' : '' ?>>
        <?php /* CheckBox chk подформы frmMinimum: отметка элемента для «Группового примечания».
                 Chk_MouseDown → xp_frmStChkEl(Код) переключает отметку, состояние — поле chk */ ?>
        <td class="g-chk"><?php if ($code !== ''): ?><input type="checkbox" class="vh-chk" data-act="Chk" data-code="<?= Html::encode($code) ?>"
                   title="Отметить для группового примечания"<?= !empty($r['chk']) ? ' checked' : '' ?>><?php endif ?></td>
        <?php foreach ($cols as [$f, , , $right]):
            $style = [];
            $c     = '';   // цвет текста
            $bold  = false;

            // --- Общие правила fnRepaintFormStat (ветка f = False, т.е. все виды кроме b) ---
            if (!$isB) {
                if ($f === 'Analog' && !empty($r['NoAnalog'])) {
                    $style[] = 'background:' . $css(16761358);          // [NoAnalog] = true
                } elseif ($f === 'Корпус' && $paint && !empty($r['IsDelayed'])) {
                    // MakeColorDolgStat: формат добавляется только при FlgPaintDolg
                    $style[] = 'background:' . $css(16737945);          // [IsDelayed] = true
                } elseif ($f === 'ГдеКупил') {
                    $mv = (int)($r['ExistMove'] ?? 0);
                    if ($mv === 1)      $style[] = 'background:' . $css(16777164);   // [ExistMove] = 1
                    elseif ($mv === 2)  $style[] = 'background:' . $css(13952764);   // [ExistMove] = 2
                } elseif ($f === 'Количество' && (int)($r['ProblKol'] ?? 0) > 0) {
                    $style[] = 'background:' . $css(65535);             // [ProblKol] > 0 — vbYellow
                } elseif ($f === 'txtSV' && (float)($r[$f] ?? 0) > 0) {
                    $c = $css(255);                                     // txtSV > 0 — красный шрифт
                    $bold = true;
                } elseif ($f === 'Код' && (int)($r['TakeMe4St'] ?? 0) === 1) {
                    $c = $css(16711680);                                // [TakeMe4St] = 1 — vbBlue
                    $bold = true;
                } elseif ($f === 'LowR' && $bnd > 0 && (float)($r[$f] ?? 0) >= $bnd) {
                    $c = $css(16711680);                                // LowR >= PriceBound — vbBlue
                    $bold = true;
                }
            } elseif ($f === 'LowR' && (int)($r['NeedOzn'] ?? 0) === 1) {
                // Вид b: единственное правило — LowR при [NeedOzn] = 1 (vbRed)
                $c = $css(255);
                $bold = true;
            }

            // --- Вид 1: состояние проблемы в «Изготовитель» и недополученное ---
            if ($vid === '1') {
                if ($f === 'Изготовитель') {
                    if ($sost === 2)      $style[] = 'background:' . $css(13434828);
                    elseif ($sost === 3)  $style[] = 'background:' . $css(10092543);
                    elseif ($sost === 4)  $style[] = 'background:' . $css(16764052);
                } elseif ($f === 'Недополучено') {
                    if ((float)($r[$f] ?? 0) > 0) $bold = true;         // > 0 — жирный
                    if ((int)($r['MainPlace'] ?? 1) === 0) {
                        $style[] = 'background:' . $css(13434828);      // [MainPlace] = 0
                    }
                }
            }

            // --- Условное форматирование колонок frmMinimum (ConditionalFormat14) ---
            // Поле18 / ПримечаниеДолг: [DfltIsp] = 1 → BackColor 16777164 (#ccffff)
            if ($f === 'ПримечаниеДолг' && (int)($r['DfltIsp'] ?? 0) === 1) {
                $style[] = 'background:' . $css(16777164);
            } elseif ($f === 'МинКоличество' && $paint && (int)($r['IsBoth'] ?? 0) === 1) {
                // MakeColorDolgStat: только при FlgPaintDolg (признак менеджера)
                $style[] = 'background:' . $css(16777164);
            } elseif ($f === 'Наименование') {
                // ExactDate([txtID])=True — жёсткий срок; DatePost([txtID])=True — срок уже наступил
                $fl = $flags[(int)$code] ?? null;
                if ($fl && $fl['ex']) {
                    $bold = true;
                } elseif ($fl && $fl['dp']) {
                    $c = '#008000';
                    $bold = true;
                }
            } elseif ($f === 'Номинал') {
                // [SostProblEl]=5 — тёмно-фиолетовый фон; [NotRec]<>0 — маджентовый жирный текст
                if ($sost === 5) {
                    $style[] = 'background:#993366';
                } elseif (!empty($r['NotRec'])) {
                    $c = '#ff00ff';
                    $bold = true;
                }
            }

            if ($c !== '') $style[] = "color:$c";
            if ($bold)     $style[] = 'font-weight:bold';
            if ($right)    $style[] = 'text-align:right';

            $v = $r[$f] ?? '';
            if (is_bool($v)) $v = $v ? 'да' : '';
            ?>
            <?php if ($f === 'RequestSch'): /* CheckBox формы: ControlSource = RequestSch */ ?>
                <td data-f="RequestSch" style="text-align:center">
                    <input type="checkbox" class="vh-chk" data-act="ReqSch" data-code="<?= Html::encode($code) ?>"
                           title="Запросить счёт"<?= (int)($r['RequestSch'] ?? 0) !== 0 ? ' checked' : '' ?>>
                </td>
            <?php elseif ($f === 'NotRec'): /* CheckBox формы NotRec — подпись «Не рек», клик переключает */ ?>
                <td data-f="NotRec" style="text-align:center">
                    <input type="checkbox" class="vh-chk" data-act="NotRec" data-code="<?= Html::encode($code) ?>"
                           title="Не рекомендуется к поставке"<?= !empty($r['NotRec']) ? ' checked' : '' ?>>
                </td>
            <?php elseif ($f === 'VP5' || $f === 'NoAnalog'): /* CheckBox формы без обработчика — только просмотр */ ?>
                <td data-f="<?= Html::encode($f) ?>" style="text-align:center">
                    <input type="checkbox" class="vh-chk" disabled
                           title="<?= $f === 'VP5' ? 'ВП5' : 'Нет аналога' ?>"<?= !empty($r[$f]) ? ' checked' : '' ?>>
                </td>
            <?php else: ?>
            <td data-f="<?= Html::encode($f) ?>"<?= $style ? ' style="' . implode(';', $style) . '"' : '' ?>
                title="<?= Html::encode((string)$v) ?>"><?= Html::encode(is_scalar($v) ? (string)$v : '') ?></td>
            <?php endif ?>
        <?php endforeach ?>
    </tr>
<?php endforeach ?>
