<?php
namespace app\modules\sklad\controllers;

use app\controllers\BaseController;
use app\modules\sklad\services\MoveElService;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Перенос элемента — форма Access frmMoveEl. Открывается поверх, как acDialog: из карточки
 * элемента (режимы 0, 1, 2) и из списка «Статистики» (режим 3, «ПЕРЕЛОЖИТЬ НА СКЛАДЕ»).
 *
 * Адрес: /sklad/move-el/view?dst=<элемент-приёмник>&rgm=<режим>[&src=<выбранный источник>].
 * Права проверяют сами процедуры (db_MakeMoveEl, db_ExecMoveEl) — как в Access, где форма
 * при открытии право не проверяет.
 */
class MoveElController extends BaseController
{
    /**
     * Форма переноса. rgm: 0 — создать задание, 1 — просмотр, 2 — правка, 3 — исполнение (набор).
     * src — элемент-источник, выбранный в fObnov (GetElem): страница перечитывается с ним.
     *
     * @doc    move-el/view
     * @legacy frmMoveEl: Form_Open (все режимы; Case 3 — SetRepl4Move 0, LstKat, SetRowS4Set), SetRs4Move (xp_MoveElGetRS),
     *         PosDst/PosSrc (xp_GetPos4Move), Dep (xp_MoveElGetDeps), FillNaklsBySrcID (xp_MoveElNakl)
     */
    public function actionView(int $dst, int $rgm, int $src = 0)
    {
        if (!in_array($rgm, MoveElService::MODES, true)) {
            throw new NotFoundHttpException('Неизвестный режим переноса');
        }

        $svc  = new MoveElService();
        $data = $rgm === 3 ? $svc->openExec($dst) : $svc->open($dst, $rgm);
        $data['srcId'] = 0;
        $data['nakls'] = [];
        $data['srcError'] = null;
        if ($data['error'] === null && $src > 0 && $rgm === 0) {
            $set = $svc->setSrc($dst, $src, $rgm);
            if ($set['ok']) {
                $data['srcRow'] = $set['src'];
                $data['srcId'] = $src;
                $data['nakls'] = $set['nakls'];
            } else {
                $data['srcError'] = $set['msg'];
            }
        }

        $this->layout = '@app/views/layouts/card';   // отдельное окно, как acDialog в Access
        return $this->render('view', ['dst' => $dst, 'rgm' => $rgm] + $data);
    }

    /**
     * Действия формы. act: SetSrc (src) — проверка выбранного в fObnov источника; CheckKol (src, kol);
     * Save (src, kol, comm, allid) — создать или изменить задание, kol < 0 — отменить правку;
     * Delete (id, mode b|d|n) — удалить задание; Dep (id, dep) — сменить подразделение;
     * DepReserve (id, prev, dep) — добавить элемент в резерв переносов 62020;
     * Pos (id, nkat, kol) — добавить (kol > 0) или удалить (kol = -1) позицию набора; Exec (id) — выполнить перенос;
     * IsExec (id) — пометить перенос исполненным; Repl (id, rgm) — снять «исполняется» при закрытии.
     *
     * @doc    move-el/view
     * @legacy frmMoveEl: fObnov ButEl_Click, CheckKolMoveEl (xp_MoveElExistKol), SaveMoveEl (xp_MoveElUpdate),
     *         DelMoveEl_Click (xp_MoveElDelNew), Dep_AfterUpdate (xp_MoveElUpdDep, xp_MoveElNeedEls, xp_MoveElExist62020),
     *         Snd2Set_Click / RemoveFromSet_Click (UpdatePosMoveEl → xp_MoveElUpdatePos), Prepare2SaveMoveEl (xp_MoveEl),
     *         IsExecute_MouseDown (SetRepl4Move 2), ClsFrm_Click (SetRepl4Move 1 → xp_MoveElChgRepl)
     */
    public function actionAct(int $dst, int $rgm)
    {
        if (!Yii::$app->request->isPost) {
            throw new BadRequestHttpException('Нужен POST.');
        }
        if (!in_array($rgm, MoveElService::MODES, true)) {
            throw new NotFoundHttpException('Неизвестный режим переноса');
        }

        $r   = Yii::$app->request;
        $svc = new MoveElService();

        Yii::$app->response->format = Response::FORMAT_JSON;
        return match ((string)$r->post('act')) {
            'SetSrc'     => $svc->setSrc($dst, (int)$r->post('src'), $rgm),
            'CheckKol'   => ['ok' => true, 'res' => $svc->checkKol((int)$r->post('src'), (float)$r->post('kol'))],
            'Save'       => ['ok' => true, 'res' => $svc->save($dst, (int)$r->post('src'), (float)$r->post('kol'),
                (string)$r->post('comm'), (int)$r->post('allid'))],
            'Delete'     => ['ok' => true, 'res' => $svc->delete((int)$r->post('id'), (string)$r->post('mode'))],
            'Dep'        => $svc->changeDep((int)$r->post('id'), $dst, (int)$r->post('dep')),
            'DepReserve' => $svc->addToReserve((int)$r->post('id'), $dst, (int)$r->post('prev'), (int)$r->post('dep')),
            'Pos'        => $svc->updatePos((int)$r->post('id'), (int)$r->post('nkat'), (int)$r->post('kol')),
            'Refresh'    => ['ok' => true] + $svc->setRows((int)$r->post('id')),   // lstSet.RowSource = lstSet.RowSource
            'Exec'       => ['ok' => true, 'msg' => $svc->execute((int)$r->post('id'))],
            'IsExec'     => $svc->chgRepl((int)$r->post('id'), 2),
            'Repl'       => $svc->chgRepl((int)$r->post('id'), 1),
            default      => ['ok' => false, 'msg' => 'Неизвестное действие'],
        };
    }
}
