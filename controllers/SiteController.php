<?php
namespace app\controllers;

use app\components\FormJournal;
use app\models\LoginForm;
use Yii;
use yii\filters\VerbFilter;

/**
 * Вход, выход, главная. Главная в пилоте = простое меню (кнопка «Закупки»),
 * frmUchet 1 в 1 делаем после пилота.
 */
class SiteController extends BaseController
{
    protected array $guestActions = ['login', 'error'];

    public function behaviors()
    {
        return array_merge(parent::behaviors(), [
            // Выход только через POST, чтобы чужая ссылка не могла разлогинить человека;
            // запись «форма закрыта» (журнал) — тоже только POST.
            'verbs' => ['class' => VerbFilter::class, 'actions' => ['logout' => ['post'], 'close-form' => ['post']]],
        ]);
    }

    public function actions()
    {
        return ['error' => ['class' => \yii\web\ErrorAction::class]];
    }

    /**
     * Главная.
     * @doc    site/index
     * @legacy frmUchet
     */
    public function actionIndex()
    {
        // Пока проверяем, что подключились под нужным логином. Потом здесь будет меню.
        $who = Yii::$app->db->createCommand('SELECT SUSER_SNAME() AS login, CURRENT_USER AS dbUser, DB_NAME() AS db')->queryOne();
        return $this->render('index', ['who' => $who]);
    }

    /**
     * Вход по SQL-логину.
     * @doc    site/login
     * @legacy вход в Access (окно SQL-аутентификации ADP)
     */
    public function actionLogin()
    {
        if (!Yii::$app->user->isGuest) {
            return $this->goHome();
        }
        $this->layout = 'login';                  // без шапки и меню
        $model = new LoginForm();
        if ($model->load(Yii::$app->request->post()) && $model->login()) {
            return $this->goBack();               // туда, куда человек шёл до входа
        }
        $model->password = '';                    // пароль обратно в форму не отдаём
        return $this->render('login', ['model' => $model]);
    }

    public function actionLogout()
    {
        Yii::$app->user->logout();                // заодно уничтожает сессию вместе с паролем
        return $this->redirect(['site/login']);
    }

    /**
     * «Форма закрыта» в журнале открытия форм — Form_Close в Access:
     * CommonStartSP6(15, "dbo.usp_WasOpenForm", Me.Name, 0, , , 255).
     * Вызывает web/js/form-journal.js при уходе со страницы экрана (sendBeacon).
     * Имя формы принимается только из документации экранов — писать в журнал можно лишь перенесённые формы.
     *
     * @legacy <любая форма Access>: Form_Close (usp_WasOpenForm 15)
     */
    public function actionCloseForm()
    {
        $form = (string)Yii::$app->request->post('form', '');
        if (FormJournal::isKnown($form)) {
            FormJournal::close($form);
        }
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        return ['ok' => true];
    }
}
