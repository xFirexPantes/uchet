<?php
namespace app\components;

use app\services\LegacySp;
use Yii;

/**
 * Журнал открытия форм: в Access его пишет почти каждая форма — при открытии (Form_Open / Form_Load,
 * код 14) и закрытии (Form_Close, код 15):
 *
 *   CommonStartSP6(14, "dbo.usp_WasOpenForm", Me.Name, 0, , , 255)
 *
 * Процедура добавляет в dbo.tmpForms строку: имя формы, код (MdlInTxt), кто и когда
 * (CURRENT_USER, GETDATE()) и номер сессии SQL. В вебе «форма» — экран; имя формы Access
 * берётся из документации экрана (front matter «access_form»), которую ведёт каждый экран.
 *
 * «Открыта» пишется после успешного рендера страницы (BaseController::afterAction), «закрыта» —
 * скриптом web/js/form-journal.js при уходе со страницы (SiteController::actionCloseForm).
 */
class FormJournal
{
    /** Имена форм Access из документации экранов — только такие имена принимаются извне. */
    private static ?array $known = null;

    /**
     * Имя формы Access для экрана модуля: modules/<модуль>/docs/<контроллер>/<действие>.md,
     * поле access_form. Экранов самого приложения (site/…) в журнале нет — их формы ещё не перенесены.
     * Если экран обслуживает несколько форм, берётся первая; действие может уточнить само
     * (BaseController::$accessForm).
     */
    public static function formOf(string $module, string $controller, string $action): ?string
    {
        if ($module === '') {
            return null;
        }
        $file = Yii::getAlias('@app') . '/modules/' . $module . '/docs/' . $controller . '/' . $action . '.md';
        if (!is_file($file)) {
            return null;
        }
        $text = file_get_contents($file);
        if ($text === false || !preg_match('/^access_form:\s*(.+)$/mi', $text, $m)) {
            return null;
        }
        return self::normalise($m[1]);
    }

    /** Form_Open / Form_Load: CommonStartSP6(14, "dbo.usp_WasOpenForm", Me.Name, 0, , , 255). */
    public static function open(string $form): void
    {
        LegacySp::sp6(14, 'dbo.usp_WasOpenForm', $form, 0, 255);
    }

    /** Form_Close: CommonStartSP6(15, "dbo.usp_WasOpenForm", Me.Name, 0, , , 255). */
    public static function close(string $form): void
    {
        LegacySp::sp6(15, 'dbo.usp_WasOpenForm', $form, 0, 255);
    }

    /** Форма с таким именем есть в документации экранов. */
    public static function isKnown(string $form): bool
    {
        return $form !== '' && in_array($form, self::known(), true);
    }

    /** Все имена форм из front matter «access_form» документации экранов. */
    private static function known(): array
    {
        if (self::$known === null) {
            self::$known = [];
            $dir = str_replace('\\', '/', Yii::getAlias('@app')) . '/modules/*/docs/*/*.md';
            foreach (glob($dir) ?: [] as $file) {
                $text = file_get_contents($file);
                if ($text === false || !preg_match('/^access_form:\s*(.+)$/mi', $text, $m)) {
                    continue;
                }
                foreach (explode(',', $m[1]) as $one) {
                    $name = self::normalise($one);
                    if ($name !== null) {
                        self::$known[] = $name;
                    }
                }
            }
            self::$known = array_values(array_unique(self::$known));
        }
        return self::$known;
    }

    /** «frmMassInputSch, frmScetaDetal» → первый; «frmFndPR (режим 11)» → без пояснения; пусто или null → null. */
    private static function normalise(string $value): ?string
    {
        $value = trim(explode(',', trim(preg_replace('/\(.*\)/u', '', $value)))[0]);
        return $value === '' || strcasecmp($value, 'null') === 0 ? null : $value;
    }
}
