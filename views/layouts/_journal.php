<?php
/**
 * Журнал открытия форм — метки для web/js/form-journal.js.
 *
 * Имя формы Access подкладывает BaseController::beforeAction, когда экран открыт как страница
 * (не AJAX-запросом). Скрипт при уходе со страницы отправляет «форма закрыта» (usp_WasOpenForm 15) —
 * Form_Close в Access.
 *
 * @var yii\web\View $this
 */

use yii\helpers\Html;
use yii\helpers\Url;

if (empty($this->params['accessForm'])) {
    return;
}
$this->registerJsFile('@web/js/form-journal.js', ['position' => \yii\web\View::POS_END]);
$this->registerMetaTag(['name' => 'access-form', 'content' => Html::encode((string)$this->params['accessForm'])], 'access-form');
$this->registerMetaTag(['name' => 'form-close-url', 'content' => Url::to(['site/close-form'])], 'form-close-url');
