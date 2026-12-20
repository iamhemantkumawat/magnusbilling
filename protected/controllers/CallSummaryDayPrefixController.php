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
        // Calculate the denominator before limiting the result to four prefixes.
        $rows = Yii::app()->db->createCommand("
            SELECT p.prefix, p.destination, totals.calls, SUM(totals.calls) OVER () AS total
            FROM (
                SELECT id_prefix, SUM(nbcall) AS calls
                FROM pkg_cdr_summary_day_prefix
                WHERE day BETWEEN :first AND :today
                GROUP BY id_prefix HAVING SUM(nbcall) > 0
            ) totals
            JOIN pkg_prefix p ON p.id = totals.id_prefix
            ORDER BY totals.calls DESC, totals.id_prefix ASC LIMIT 4
        ")->queryAll(true, [
            ':first' => date('Y-m-d', strtotime('-6 days')),
            ':today' => date('Y-m-d'),
        ]);
        echo json_encode(['success' => true, 'rows' => $rows]);
    }
}
