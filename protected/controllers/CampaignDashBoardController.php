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

        $pkCount = is_array($attributes) || is_object($attributes) ? $attributes : [];
        for ($i = 0; $i < count($pkCount); $i++) {
            //get all campaign phonebook
            $modelCampaignPhonebook = CampaignPhonebook::model()->findAll('id_campaign = :key', [':key' => $attributes[$i]['id']]);

            $ids_phone_books = [];
            foreach ($modelCampaignPhonebook as $key => $phonebook) {
                $ids_phone_books[] = $phonebook->id_phonebook;
            }

            //Calls Being Placed
            $modelCallOnline = CallOnLine::model()->count('id_user = :key AND sip_account LIKE :key1 ',
                [
                    ':key'  => $attributes[$i]['id_user'],
                    ':key1' => 'MC!' . $attributes[$i]['name'] . '%',
                ]);
            $attributes[$i]['callsPlaced'] = $modelCallOnline;

            // Calls Ringing
            $modelCallOnline = CallOnLine::model()->count('id_user = :key AND status LIKE :key1 ',
                [
                    ':key'  => $attributes[$i]['id_user'],
                    ':key1' => 'Ring%',
                ]);
            $attributes[$i]['callsringing'] = $modelCallOnline;

            //Calls in Transfer
            $modelCallOnline = CallOnLine::model()->count('id_user = :key AND status = :key1 ',
                [
                    ':key'  => $attributes[$i]['id_user'],
                    ':key1' => 'Up',
                ]);
            $attributes[$i]['callsInTransfer'] = $modelCallOnline;

            //Calls Transfered
            $criteria = new CDbCriteria();
            $criteria->addInCondition('id_phonebook', $ids_phone_books);
            $criteria->addCondition('info LIKE "Forward DTMF%"');
            $modelPhoneNumber                  = PhoneNumber::model()->count($criteria);
            $attributes[$i]['callsTransfered'] = $modelPhoneNumber;

            //Total Numbers
            $criteria = new CDbCriteria();
            $criteria->addInCondition('id_phonebook', $ids_phone_books);
            $modelPhoneNumber                    = PhoneNumber::model()->count($criteria);
            $attributes[$i]['callsTotalNumbers'] = $modelPhoneNumber;

            //Diales Today
            $modelCdr = CampaignReport::model()->count('unix_timestamp > :key AND id_campaign = :key1',
                [
                    ':key'  => strtotime(date('Y-m-d')),
                    ':key1' => $attributes[$i]['id'],
                ]);
            $attributes[$i]['callsDialedtoday'] = $modelCdr;

            //Leads Remaining to Dial
            $criteria = new CDbCriteria();
            $criteria->addInCondition('id_phonebook', $ids_phone_books);
            $criteria->addCondition('status = :key');
            $criteria->params[':key']              = 1;
            $modelPhoneNumber                      = PhoneNumber::model()->count($criteria);
            $attributes[$i]['callsRemaningToDial'] = $modelPhoneNumber;

            $run = CampaignRun::model()->find([
                'condition' => 'id_campaign = :campaign AND id_user = :owner',
                'params'    => [':campaign' => (int) $attributes[$i]['id'], ':owner' => (int)$attributes[$i]['id_user']],
                'order'     => 'id DESC',
            ]);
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
                $attributes[$i]['runActive'] = (int)$run->active_count;
                $attributes[$i]['runRetries'] = (int)$run->retry_count;
                $done = max(0, $run->total_numbers - $run->remaining_count);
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
