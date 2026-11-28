<?php
/**
 * Счета элемента — подформа s (SubFrmStatSch) формы frmSt.
 *
 * Источник: exec dbo.xp_SubFrmStatSch @txtID, @Rgm. В виде b процедура отдаёт историю
 * элемента (xp_HistoryElem: приход и оплаты, сроки, гарантия), в остальных видах —
 * открытые позиции счетов (Количество − пришло > 0).
 *
 * Колонки — поля подформы (StatColumns::schColumns). Как в Access:
 *   - «Проб» — красным;
 *   - двойной щелчок по «Дата пост.» и «1 дата пост.» открывает календарь и меняет срок
 *     (СрокПоставки_DblClick / FirstSrokPost_DblClick) — обработчик в index.php;
 *   - кнопка «Счёт» (ShowSch) открывает карточку счёта (frmMassInputSch → zakupki/schet/view)
 *     по PredShcID; в виде b её нет.
 *
 * data-id — PredShcID позиции, data-allid — AllID позиции (нужен для смены срока);
 * в data-v ячеек — значение из процедуры, как есть.
 *
 * @var array $rows
 * @var array $cols    колонки из StatColumns::schColumns()
 * @var string $vid    вид списка
 * @var string $empty   текст для пустого списка
 * @var string|null $error
 */

use app\modules\zakupki\services\StatColumns;
use yii\helpers\Html;
use yii\helpers\Url;

/** Дата Access dd.mm.yy из 'YYYY-MM-DD hh:mm:ss'. */
$dmy = static function ($v): string {
    $s = substr((string)$v, 0, 10);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)
        ? substr($s, 8, 2) . '.' . substr($s, 5, 2) . '.' . substr($s, 2, 2)
        : (string)$v;
};

/** Число как General Number: 1 234,5 без лишних нулей. */
$num = static function ($v): string {
    if (!is_numeric($v)) {
        return (string)$v;
    }
    $s = number_format((float)$v, 2, ',', ' ');
    $s = rtrim(rtrim($s, '0'), ',');
    return $s === '' || $s === '-' ? '0' : $s;
};

$empty = $empty ?? 'Записей нет';
$isB = ($vid ?? '') === 'b';

if ($error): ?>
    <div class="vh-alert"><?= Html::encode($error) ?></div>
<?php endif ?>
<?php if (!$rows && !$error): ?>
    <div class="vh-stub"><?= Html::encode($empty) ?></div>
<?php endif ?>
<?php if ($rows): ?>
    <table class="vh-list" id="stSchList">
        <colgroup>
            <?php foreach ($cols as [, , $w]): ?>
                <col<?= $w ? ' style="width:' . (int)$w . 'px"' : '' ?>>
            <?php endforeach ?>
            <?php if (!$isB): ?><col><?php endif ?>
        </colgroup>
        <thead>
        <tr>
            <?php foreach ($cols as [, $title]): ?>
                <th><?= Html::encode($title) ?></th>
            <?php endforeach ?>
            <?php if (!$isB): ?><th></th><?php endif ?>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r):
            $schId = (int)($r['PredShcID'] ?? 0);
            ?>
            <tr data-id="<?= $schId ?>" data-allid="<?= (int)($r['AllID'] ?? 0) ?>">
                <?php foreach ($cols as [$f, , , $right]):
                    $v = $r[$f] ?? '';
                    if (is_bool($v)) $v = $v ? 'да' : '';
                    $raw   = is_scalar($v) ? (string)$v : '';
                    $text  = in_array($f, StatColumns::SCH_DATES, true) ? $dmy($raw) : ($right ? $num($raw) : $raw);
                    $style = [];
                    if ($right) $style[] = 'text-align:right';
                    if (in_array($f, StatColumns::SCH_RED, true)) $style[] = 'color:#c00';
                    $edit  = in_array($f, StatColumns::SCH_EDIT_DATES, true);
                    $title = $edit ? $raw . ' — двойной щелчок: изменить срок' : $raw;
                    ?>
                    <td data-f="<?= Html::encode($f) ?>" data-v="<?= Html::encode($raw) ?>"<?= $edit ? ' class="sch-edit"' : '' ?><?= $style ? ' style="' . implode(';', $style) . '"' : '' ?>
                        title="<?= Html::encode($title) ?>"><?= Html::encode($text) ?></td>
                <?php endforeach ?>
                <?php /* ShowSch: карточка счёта по PredShcID (IsNull(PredShcID) — кнопка ничего не делает) */ ?>
                <?php if (!$isB): ?>
                    <td class="sch-btn"><?php if ($schId !== 0): ?><a class="vh-btn vh-btn-xs sch-open" href="<?= Url::to(['/zakupki/schet/view', 'id' => $schId]) ?>" target="_blank" rel="noopener" title="Открыть счёт">Счёт</a><?php endif ?></td>
                <?php endif ?>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
<?php endif ?>
