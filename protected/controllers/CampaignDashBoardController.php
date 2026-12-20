<?php
/**
 * Acoes do modulo "Campaign".
 *
 * =======================================
 * ###################################
 * MagnusBilling
 *
 * @package MagnusBilling
 * @author Adilson Leffa Magnus.
 * @copyright Copyright (C) 2005 - 2023 MagnusSolution. All rights reserved.
 * ###################################
 *
 * This software is released under the terms of the GNU Lesser General Public License v2.1
 * A copy of which is available from http://www.gnu.org/copyleft/lesser.html
 *
 * Please submit bug reports, patches, etc to https://github.com/magnusbilling/mbilling/issues
 * =======================================
 * Magnusbilling.com <info@magnusbilling.com>
 * 28/10/2012
 */

class CampaignDashBoardController extends Controller
{
    public $attributeOrder = 't.id DESC';
    public $extraValues    = ['idUser' => 'username'];
    private $uploaddir;

    public function init()
    {
        $this->instanceModel = new Campaign;
        $this->abstractModel = Campaign::model();
        $this->titleReport   = Yii::t('zii', 'Campaign');
        parent::init();
    }

    public function extraFilterCustomClient($filter)
    {
        $filter .= ' AND t.id_user = :clfby';

        $this->paramsFilter[':clfby'] = Yii::app()->session['id_user'];


        return $filter;
    }

    public function setAttributesModels($attributes, $models)
    {

        if (!$attributes) return $attributes;
        $ids = implode(',', array_map('intval', array_column($attributes, 'id')));
        if ($ids === '') return $attributes;
        // One indexed latest-run lookup per visible campaign in a single round trip.
        $rows = Yii::app()->db->createCommand("SELECT r.* FROM pkg_campaign c
            JOIN pkg_campaign_run r ON r.id=(SELECT MAX(x.id) FROM pkg_campaign_run x
            WHERE x.id_campaign=c.id AND x.id_user=c.id_user) WHERE c.id IN ($ids)")->queryAll();
        $runs = array_column($rows, null, 'id_campaign');
        foreach ($attributes as $i => $campaign) {
            $run = (object)($runs[$campaign['id']] ?? []);
            $attributes[$i]['runId'] = isset($run->id) ? (int) $run->id : 0;
            $attributes[$i]['runStatus'] = isset($run->status) ? $run->status : 'idle';
            $attributes[$i]['runQueued'] = 0;
            $attributes[$i]['runAnswered'] = 0;
            $attributes[$i]['runFailed'] = 0;
            if (isset($run->id)) {
                $attributes[$i]['callsTotalNumbers'] = (int)$run->total_numbers;
                $attributes[$i]['runQueued'] = (int)$run->queued_count;
                $attributes[$i]['runAnswered'] = (int)$run->answered_count;
                $attributes[$i]['runFailed'] = (int)$run->failed_count;
                $attributes[$i]['callsRemaningToDial'] = (int)$run->remaining_count;
                $attributes[$i]['runCancelled'] = (int)$run->cancelled_count;
                $attributes[$i]['runActive'] = (int)$run->active_count;
                $attributes[$i]['runRetries'] = (int)$run->retry_count;
                $done = max(0, $run->total_numbers - $run->remaining_count - $run->cancelled_count);
                $started = strtotime($run->started_at ?: '');
                $elapsed = time() - $started;
                // Average throughput includes pauses and gaps in scheduled calling windows.
                if ($run->status === 'running' && $started && $elapsed >= 60 && $done >= 3 && $run->remaining_count > 0) {
                    $attributes[$i]['runEta'] = ceil($elapsed * $run->remaining_count / $done);
                }
                $attributes[$i]['runProgress'] = $run->total_numbers
                    ? floor(100 * $done / $run->total_numbers) : 0;
                $attributes[$i]['voiceSpent'] = $run->voice_spent;
                $attributes[$i]['voiceBudget'] = $run->voice_budget;
                $attributes[$i]['runError'] = $run->last_error;
            }

        }

        return $attributes;
    }

}
