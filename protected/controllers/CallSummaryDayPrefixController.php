<?php

class CallSummaryDayPrefixController extends CallSummaryPrefixController
{
    public $attributeOrder = 'day DESC, id_prefix ASC';

    public function init()
    {
        $this->instanceModel = new CallSummaryDayPrefix;
        $this->abstractModel = CallSummaryDayPrefix::model();
        $this->titleReport = Yii::t('zii', 'Summary Day Prefix');
        parent::init();
    }

    public function actionTopDestinations()
    {
        if (!Yii::app()->session['isAdmin'] || !empty(Yii::app()->session['adminLimitUsers'])) {
            throw new CHttpException(403);
        }
        $this->checkActionAccess([], $this->instanceModel->getModule(), 'canRead');
        $today = date('Y-m-d');
        $period = $_POST['period'] ?? 'day';
        if (!in_array($period, ['day', 'week'], true)) {
            throw new CHttpException(400, 'Invalid period.');
        }
        $day = $period === 'week' ? $today : ($_POST['day'] ?? $today);
        $parsed = is_string($day) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $day)
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $day) : false;
        if (!$parsed || $parsed->format('Y-m-d') !== $day || $day > $today) {
            throw new CHttpException(400, 'Choose today or a previous date.');
        }
        $first = $period === 'week' ? $parsed->modify('-6 days')->format('Y-m-d') : $day;
        // Calculate the denominator before limiting the result to four prefixes.
        $rows = Yii::app()->db->createCommand("
            SELECT p.prefix, p.destination, totals.calls, SUM(totals.calls) OVER () AS total
            FROM (
                SELECT id_prefix, SUM(nbcall) AS calls
                FROM pkg_cdr_summary_day_prefix
                WHERE day BETWEEN :first AND :day
                GROUP BY id_prefix HAVING SUM(nbcall) > 0
            ) totals
            JOIN pkg_prefix p ON p.id = totals.id_prefix
            ORDER BY totals.calls DESC, totals.id_prefix ASC LIMIT 4
        ")->queryAll(true, [':first' => $first, ':day' => $day]);
        echo json_encode(['success' => true, 'day' => $day, 'today' => $today, 'rows' => $rows]);
    }
}
