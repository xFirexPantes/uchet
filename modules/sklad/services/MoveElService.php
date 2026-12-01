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
     * Form_Open, режим 3 (исполнение): задание читается как в режимах 1–2 (ResetRepl = 0), помечается
     * «исполняется» (SetRepl4Move ID, 0 → xp_MoveElChgRepl, Repl = 2 — правка блокируется), затем набор:
     * lstKat = xp_MoveElGetKatNew SrcID, lstSet = xp_MoveElGetPos ID, AlreadyKol = xp_MoveElGetAlreadyKol ID.
     *
     * @return array{dstRow:?array, task:?array, srcRow:?array, deps:array, kats:array, set:array, alreadyKol:int, error:?string}
     */
    public function openExec(int $dst): array
    {
        $data = $this->open($dst, 3);
        if ($data['error'] !== null || ($data['task'] ?? null) === null) {
            $data['kats'] = []; $data['set'] = []; $data['alreadyKol'] = 0;
            return $data;
        }

        $id  = (int)$data['task']['ID'];
        $src = (int)$data['task']['SrcID'];
        try {
            $this->chgRepl($id, 0);
            $data['kats'] = $src > 0 ? $this->kats($src) : [];
            $set = $this->setRows($id);
            $data['set'] = $set['rows'];
            $data['alreadyKol'] = $set['alreadyKol'];
        } catch (\Throwable $e) {
            Yii::error('frmMoveEl исполнение ' . $dst . ': ' . $e->getMessage(), __METHOD__);
            $data['kats'] = []; $data['set'] = []; $data['alreadyKol'] = 0;
            $data['error'] = 'Не удалось открыть исполнение переноса: ' . $e->getMessage();
        }

        return $data;
    }

    /**
     * «Доступно» — LstKat.RowSource = xp_MoveElGetKatNew SrcID. Процедура возвращает один из трёх наборов:
     * катушки (Катушка, Остаток, в работе, IsUpak = 0), упаковки (Упаковка, Остаток, в работе, IsUpak = тип)
     * или, если тех и других нет, свободное количество элемента (0 as Катушка). Приводим к одному набору полей:
     * nkat (0 — весь элемент), ost, inwork, isUpak, kind ('kat' | 'upak' | 'el').
     */
    public function kats(int $src): array
    {
        $out = [];
        foreach (ProcRunner::rows('dbo.xp_MoveElGetKatNew', ['SkladID' => $src]) as $r) {
            $kind = array_key_exists('Упаковка', $r) ? 'upak' : (array_key_exists('IsUpak', $r) ? 'kat' : 'el');
            $out[] = [
                'nkat' => (int)($r['Катушка'] ?? $r['Упаковка'] ?? 0),
                'ost' => (float)($r['Остаток'] ?? 0),
                'inwork' => (string)($r['в работе'] ?? ''),
                'isUpak' => array_key_exists('IsUpak', $r) ? (int)$r['IsUpak'] : 0,
                'kind' => $kind,
            ];
        }
        return $out;
    }

    /**
     * SetRowS4Set: lstSet = xp_MoveElGetPos ID (IDMove, Кат, Кол, Состояние);
     * AlreadyKol = xp_MoveElGetAlreadyKol ID (CommonStartSP1 — сумма ещё не исполненных позиций).
     *
     * @return array{rows:array, alreadyKol:int}
     */
    public function setRows(int $id): array
    {
        return [
            'rows' => ProcRunner::rows('dbo.xp_MoveElGetPos', ['ID' => $id]),
            'alreadyKol' => LegacySp::sp1($id, 'dbo.xp_MoveElGetAlreadyKol', 0),
        ];
    }

    /**
     * UpdatePosMoveEl: xp_MoveElUpdatePos ID, NKat (упаковка — отрицательный), Kol (-1 — удалить позицию).
     * res >= 0 — набрано (сумма позиций); -3 — «Данный перенос уже закрыт. Его изменение невозможно»;
     * -4 — «В наборе уже есть такая катушка»; иначе — «Не удалось изменить запись».
     * После изменения Access перечитывает набор и ставит AlreadyKol = res.
     *
     * @return array{ok:bool, msg:?string, set?:array, alreadyKol?:int}
     */
    public function updatePos(int $id, int $nkat, int $kol): array
    {
        $res = (int)$this->out('DECLARE @r int; EXEC dbo.xp_MoveElUpdatePos ?, ?, ?, @r OUTPUT; SELECT @r',
            [$id, $nkat, $kol]);
        if ($res < 0) {
            $msg = match ($res) {
                -3 => 'Данный перенос уже закрыт. Его изменение невозможно',
                -4 => 'В наборе уже есть такая катушка',
                default => 'Не удалось изменить запись',
            };
            return ['ok' => false, 'msg' => $msg];
        }
        $set = $this->setRows($id);
        return ['ok' => true, 'msg' => null, 'set' => $set['rows'], 'alreadyKol' => $res];
    }

    /**
     * Сам перенос (Prepare2SaveMoveEl, Dep = 3): xp_MoveEl ID → текст результата:
     * «Перенос завершён», «Перенос завершён, но требуемое кол. не набрано», «Нечего переносить»,
     * «Не найдено задание для переноса», «У Вас нет прав на данное действие», «Невозможно уменьшить кол.на складе»,
     * «На катушке (упаковке) № … нет необходимого кол-ва», «Не выбраны дата коды», «Не удалось перенести элемент».
     */
    public function execute(int $id): string
    {
        try {
            $v = Yii::$app->db->createCommand('SET NOCOUNT ON; DECLARE @r nvarchar(255); EXEC dbo.xp_MoveEl ?, @r OUTPUT; SELECT @r', [1 => $id])->queryScalar();
        } catch (\Throwable $e) {
            Yii::error('xp_MoveEl ' . $id . ': ' . $e->getMessage(), __METHOD__);
            return 'Не удалось перенести элемент';
        }
        return $v === null || $v === false ? '' : (string)$v;
    }

    /**
     * SetRepl4Move: xp_MoveElChgRepl ID, Rgm — 0 «исполняется» (Repl = 2), 1 снять (2 → 1), 2 «исполнен» (Repl = 3).
     * Право db_ExecMoveEl проверяет процедура; без него ничего не меняется.
     */
    public function chgRepl(int $id, int $rgm): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'msg' => 'Не найдено задание для переноса'];
        }
        try {
            ProcRunner::exec('dbo.xp_MoveElChgRepl', ['ID' => $id, 'Rgm' => $rgm]);
        } catch (\Throwable $e) {
            Yii::error('xp_MoveElChgRepl ' . $id . '/' . $rgm . ': ' . $e->getMessage(), __METHOD__);
            return ['ok' => false, 'msg' => 'Не удалось изменить состояние переноса'];
        }
        return ['ok' => true];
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
