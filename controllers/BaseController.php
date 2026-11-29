<?php
namespace app\controllers;

use app\components\FormJournal;
use Yii;
use yii\db\Exception as DbException;
use yii\filters\AccessControl;
use yii\web\Controller;

/**
 * Предок всех контроллеров, в том числе в модулях (modules/zakupki/controllers/...).
 * Аналог общего модуля VBA, который вызывает каждая форма.
 *
 * Что делает:
 *  1) без входа никуда не пускает (кроме страниц, перечисленных в $guestActions);
 *  2) если пароль в SQL Server сменили или логин заблокировали, выкидывает на вход,
 *     а не показывает страшную ошибку;
 *  3) ведёт журнал открытия форм (usp_WasOpenForm 14/15), как Form_Open / Form_Close в Access.
 *
 * SESSION_CONTEXT ставить не нужно: веб работает под логином самого человека,
 * поэтому CURRENT_USER, IS_MEMBER и триггеры аудита видят его, как в Access.
 */
class BaseController extends Controller
{
    /** Экшены, доступные без входа. В SiteController это login и error. */
    protected array $guestActions = [];

    /**
     * Форма Access, которую открывает действие, — для журнала открытия форм.
     * false — взять из документации экрана (access_form); строка — задать самому, если экран
     * обслуживает несколько форм (карточка счёта: frmMassInputSch или frmScetaDetal); null — не журналировать.
     */
    public $accessForm = false;

    /** Форма, открытая этим запросом (журнал). */
    private ?string $journalForm = null;

    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => array_merge(
                    $this->guestActions ? [['allow' => true, 'actions' => $this->guestActions]] : [],
                    [['allow' => true, 'roles' => ['@']]]   // '@' = любой вошедший
                ),
            ],
        ];
    }

    public function beforeAction($action)
    {
        if (!Yii::$app->user->isGuest) {
            try {
                Yii::$app->db->open();
            } catch (DbException $e) {
                Yii::warning('Подключение ' . Yii::$app->user->id . ': ' . $e->getMessage(), __METHOD__);
                Yii::$app->user->logout();
                Yii::$app->session->setFlash('error', 'Сеанс завершён: не удалось подключиться к базе под вашим логином. Войдите заново.');
                $this->redirect(Yii::$app->user->loginUrl);
                return false;
            }
        }

        // Журнал открытия форм: имя формы Access берём из документации экрана. Сама запись —
        // в afterAction, после успешного рендера: ошибки и редиректы в журнал не попадают.
        // Имя уходит в <head> (views/layouts/_journal.php) — оттуда его читает скрипт закрытия страницы.
        if (!Yii::$app->request->isAjax && !Yii::$app->request->isPjax) {
            $this->journalForm = $this->accessForm === false
                ? FormJournal::formOf((string)$this->module->getUniqueId(), $this->id, $action->id)
                : $this->accessForm;
            if ($this->journalForm !== null) {
                Yii::$app->view->params['accessForm'] = $this->journalForm;
            }
        }

        return parent::beforeAction($action);
    }

    /** Form_Open / Form_Load в Access: CommonStartSP6(14, "dbo.usp_WasOpenForm", Me.Name, 0, , , 255). */
    public function afterAction($action, $result)
    {
        // Только когда страница действительно отдана: HTML, без ошибки (4xx/5xx) и без редиректа
        if ($this->journalForm !== null
            && Yii::$app->response->format === \yii\web\Response::FORMAT_HTML
            && Yii::$app->response->statusCode < 300) {
            FormJournal::open($this->journalForm);
        }

        return parent::afterAction($action, $result);
    }
}
