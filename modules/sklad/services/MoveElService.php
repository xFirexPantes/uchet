<?php
namespace app\modules\sklad\services;

use app\services\LegacySp;
use app\services\ProcRunner;
use Yii;

/**
 * Перенос элемента — форма Access frmMoveEl: задание перенести количество с элемента-источника
 * на элемент-приёмник («ПЕРЕЛОЖИТЬ НА СКЛАДЕ»).
 *
 * Форма открывается с OpenArgs = DstID & Rgm:
 *   0 — создать задание, 1 — просмотр, 2 — правка, 3 — исполнение (набор катушек и упаковок).
 *
 * Перенесены режимы 0–2. Режим 3, письма по подразделению (MoveElSendMlByDep, xp_MoveElGetMail)
 * и дата-коды (xp_DataCodeRS) — следующие шаги.
 *
 * @legacy frmMoveEl: Form_Open, SetRs4Move, Prepare2SaveMoveEl, SaveMoveEl, DelMoveEl_Click,
 *         Dep_AfterUpdate, CheckKolMoveEl, ClsFrm_Click, FillNaklsBySrcID; fObnov: ButEl_Click
 */
class MoveElService
{
    /** Режимы формы (последний знак OpenArgs). */
    public const MODES = [0, 1, 2, 3];

    /** Колонки списков позиций PosDst / PosSrc (ColumnWidths «0;1590;1589;…»: SkladID и PG скрыты), твипы / 15. */
    public const POS_COLS = [
        ['Элемент', 'Элемент', 106, []], ['Серия', 'Серия', 106, []], ['Наименование', 'Наименование', 106, []],
        ['Номинал', 'Номинал', 106, []], ['Корпус', 'Корпус', 106, []], ['Количество', 'Кол-во', 106, ['al' => 'r']],
    ];

    /** Колонки списка накладных источника lstNakl (xp_MoveElNakl; ColumnWidths «0;1134;1250;1477;…», AllID скрыт). */
    public const NAKL_COLS = [
        ['Количество', 'Кол-во', 76, ['al' => 'r']], ['ЦенаОптовая', 'Цена опт.', 83, ['al' => 'r']],
        ['НомерСчета', 'Счёт', 99, []], ['ДатаСчета', 'Дата счёта', 99, ['fmt' => 'Short Date']],
        ['Поставщик', 'Поставщик', 99, []], ['НомерНакладной', 'Накладная', 99, []],
        ['ДатаНакладной', 'Дата накл.', 98, ['fmt' => 'Short Date']],
    ];

    /**
     * Form_Open + SetRs4Move: DstID = Left(OpenArgs, Len − 1), Rgm = Right(OpenArgs, 1).
     * PosDst = xp_GetPos4Move DstID; во всех режимах, кроме 0, — задание из xp_MoveElGetRS
     * (в режиме 2 с ResetRepl = 1). Нет задания — «у данного элемента нет задания по переносу»
     * и форма закрывается.
     *
     * @return array{dstRow:?array, task:?array, srcRow:?array, deps:array, error:?string}
     */
    public function open(int $dst, int $rgm): array
    {
        $res = ['dstRow' => null, 'task' => null, 'srcRow' => null, 'deps' => [], 'error' => null];
        if ($dst <= 0) {
            $res['error'] = 'Не указан элемент-приёмник';
            return $res;
        }

        try {
            $res['dstRow'] = ProcRunner::row('dbo.xp_GetPos4Move', ['SkladID' => $dst]);
            if ($res['dstRow'] === null) {
                $res['error'] = 'Элемент-приёмник не найден';
                return $res;
            }
            if ($rgm !== 0) {
                $tasks = ProcRunner::rows('dbo.xp_MoveElGetRS', ['ID' => $dst, 'ResetRepl' => $rgm === 2 ? 1 : 0]);
                if (!$tasks) {
                    $res['error'] = 'у данного элемента нет задания по переносу';
                    return $res;
                }
                $res['task'] = $tasks[0];
                if ((int)($tasks[0]['SrcID'] ?? 0) > 0) {
                    $res['srcRow'] = ProcRunner::row('dbo.xp_GetPos4Move', ['SkladID' => (int)$tasks[0]['SrcID']]);
                }
            }
            $res['deps'] = $this->deps();
        } catch (\Throwable $e) {
            Yii::error('frmMoveEl ' . $dst . '/' . $rgm . ': ' . $e->getMessage(), __METHOD__);
            $res['error'] = 'Не удалось открыть форму переноса: ' . $e->getMessage();
        }

        return $res;
    }

    /** Dep.RowSource = exec dbo.xp_MoveElGetDeps (ID, txt): 1 Техподдержка, 2 Участок входного контроля, 3 Склад. */
    public function deps(): array
    {
        $out = [];
        foreach (ProcRunner::rows('dbo.xp_MoveElGetDeps') as $r) {
            $out[] = [(int)($r['ID'] ?? 0), (string)($r['txt'] ?? '')];
        }
        return $out;
    }

    /**
     * Выбор элемента-источника — GetElem_Click открывает fObnov; его ButEl_Click (блок «frmMoveEl
     * открыт») проверяет: приёмник = источник — «Невозможен перенос элемента в себя», количество
     * источника <= 0 — «Количество должно быть больше 0». Затем PosSrc.RowSource = xp_GetPos4Move SrcID
     * и FillNaklsBySrcID (режим 0): lstNakl = xp_MoveElNakl SrcID.
     *
     * Проверка «на складе ТОРЭКС недостаточное количество» (xp_IsTorexEl + GetKolFrom1CIfExist)
     * не перенесена: GetKolFrom1CIfExist — общая функция VBA, её текста нет.
     *
     * @return array{ok:bool, src:?array, nakls:array, msg:?string}
     */
    public function setSrc(int $dst, int $src, int $rgm): array
    {
        if ($src <= 0) {
            return ['ok' => false, 'src' => null, 'nakls' => [], 'msg' => 'Выберите элемент'];
        }
        if ($src === $dst) {
            return ['ok' => false, 'src' => null, 'nakls' => [], 'msg' => 'Невозможен перенос элемента в себя'];
        }

        try {
            $row = ProcRunner::row('dbo.xp_GetPos4Move', ['SkladID' => $src]);
            if ($row === null) {
                return ['ok' => false, 'src' => null, 'nakls' => [], 'msg' => 'Элемент-источник не найден'];
            }
            if ((float)($row['Количество'] ?? 0) <= 0) {
                return ['ok' => false, 'src' => null, 'nakls' => [], 'msg' => 'Количество должно быть больше 0'];
            }
            $nakls = $rgm === 0 ? ProcRunner::rows('dbo.xp_MoveElNakl', ['SkladID' => $src]) : [];
        } catch (\Throwable $e) {
            Yii::error('frmMoveEl: источник ' . $src . ': ' . $e->getMessage(), __METHOD__);
            return ['ok' => false, 'src' => null, 'nakls' => [], 'msg' => 'Не удалось выбрать элемент-источник: ' . $e->getMessage()];
        }

        return ['ok' => true, 'src' => $row, 'nakls' => $nakls, 'msg' => null];
    }

    /**
     * CheckKolMoveEl: CommonStartSP4(PosSrc, xp_MoveElExistKol, Kol, 0, , adInteger, adInteger).
     * 0 — свободное количество есть; 1 — «Нет свободного количества для переноса»;
     * 2 — компоненты входят в резервы («…осуществить перенос?»).
     */
    public function checkKol(int $src, float $kol): int
    {
        return LegacySp::sp4($src, 'dbo.xp_MoveElExistKol', (int)$kol, 0, 'int', 'int');
    }

    /**
     * SaveMoveEl: xp_MoveElUpdate SrcID, DstID, Kol, Comm, AllID → res.
     * res > 0 — ID задания (создано или изменено); -2 — «У Вас нет прав на данное действие»;
     * -3 — «Данный перенос находится в процессе исполнения. Его изменение невозможно»;
     * иначе (Kol > 0) — «Не удалось сохранить запись». Kol <= 0 — отменить правку (Repl = 0 → 1).
     * Ошибка SQL — 0 и запись в лог (как Dflt в CommonStartSP).
     */
    public function save(int $dst, int $src, float $kol, string $comm, int $allId): int
    {
        return (int)$this->out('DECLARE @r int; EXEC dbo.xp_MoveElUpdate ?, ?, ?, ?, ?, @r OUTPUT; SELECT @r',
            [$src, $dst, (int)$kol, mb_substr($comm, 0, 255), $allId]);
    }

    /**
     * DelMoveEl_Click: CommonStartSP6(ID, xp_MoveElDelNew, 'b'|'d'|'n', 0, , 1).
     * 'b' — проверить резерв переносов 62020: 1 удалено, 2 нет прав, 3 не найдено, 4 элемент в резерве
     * (вопрос «Удалить элемент из этого резерва?»: 'd' — удалить и из резерва, 'n' — только задание).
     */
    public function delete(int $id, string $mode): int
    {
        if (!in_array($mode, ['b', 'd', 'n'], true)) {
            $mode = 'b';
        }
        return LegacySp::sp6($id, 'dbo.xp_MoveElDelNew', $mode, 0, 1);
    }

    /**
     * Dep_AfterUpdate: CommonStartSP6(ID, xp_MoveElUpdDep, Dep, 0, , 10) меняет подразделение и
     * возвращает прежнее. Для подразделений 2 и 3 — долг приёмника xp_MoveElNeedEls(DstID):
     * 0 — «Нет долгов по элементу. Добавить его в резерв, чтобы начать перенос?» (затем addToReserve).
     * Письмо по подразделению (MoveElSendMlByDep) — на шаге 3.
     *
     * @return array{ok:bool, prev:int, dep:int, need:?int, ask:bool, msg:?string}
     */
    public function changeDep(int $id, int $dst, int $dep): array
    {
        $prev = LegacySp::sp6($id, 'dbo.xp_MoveElUpdDep', (string)$dep, 0, 10);
        $need = in_array($dep, [2, 3], true) ? LegacySp::sp1($dst, 'dbo.xp_MoveElNeedEls', 0) : null;

        return ['ok' => true, 'prev' => $prev, 'dep' => $dep, 'need' => $need, 'ask' => $need === 0, 'msg' => null];
    }

    /**
     * Ответ «да» на «Нет долгов по элементу…»: xp_MoveElExist62020(DstID) добавляет элемент в резерв
     * переносов 62020. -1 — уже содержится в резерве; > 0 — добавлен; иначе — откат подразделения
     * на прежнее и «Не удалось добавить элемент в резерв 62020».
     *
     * @return array{ok:bool, prev:int, dep:int, reserve:int, msg:?string}
     */
    public function addToReserve(int $id, int $dst, int $prev, int $dep): array
    {
        $ex = LegacySp::sp1($dst, 'dbo.xp_MoveElExist62020', 0);
        $res = ['ok' => true, 'prev' => $prev, 'dep' => $dep, 'reserve' => $ex, 'msg' => null];

        if ($ex === -1) {
            $res['msg'] = 'Элемент уже содержится в резерве для переноса, Id резерва 62020. Откорректируйте количество в резерве, чтобы по элементу появились долги';
        } elseif ($ex <= 0) {
            LegacySp::sp6($id, 'dbo.xp_MoveElUpdDep', (string)$prev, 0, 10);
            $res['dep'] = $prev;
            $res['ok'] = false;
            $res['msg'] = 'Не удалось добавить элемент в резерв 62020';
        }

        return $res;
    }

    /**
     * EXEC с позиционными параметрами и целым OUTPUT (как CommonStartSP*, но с любым набором
     * параметров). Ошибка SQL — null и запись в лог.
     */
    private function out(string $sql, array $values): ?int
    {
        $bind = [];
        foreach (array_values($values) as $i => $v) {
            $bind[$i + 1] = $v;
        }
        try {
            $v = Yii::$app->db->createCommand('SET NOCOUNT ON; ' . $sql, $bind)->queryScalar();
        } catch (\Throwable $e) {
            Yii::error('frmMoveEl: ' . $e->getMessage(), __METHOD__);
            return null;
        }
        return $v === null || $v === false ? null : (int)$v;
    }
}
