<?php

class CampaignRun extends Model
{
    protected $_module = 'campaign';

    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    public function tableName()
    {
        return 'pkg_campaign_run';
    }

    public function primaryKey()
    {
        return 'id';
    }

    public function rules()
    {
        return $this->getExtraField([
            ['id_campaign, id_user, total_numbers, queued_count, active_count, answered_count, failed_count, retry_count', 'numerical', 'integerOnly' => true],
            ['status', 'length', 'max' => 20],
            ['started_at, paused_at, stopped_at, completed_at, last_error', 'length', 'max' => 255],
        ]);
    }

    public function relations()
    {
        return [
            'idCampaign' => [self::BELONGS_TO, 'Campaign', 'id_campaign'],
            'idUser'     => [self::BELONGS_TO, 'User', 'id_user'],
        ];
    }

    public static function createForCampaign($campaign, $status = 'running')
    {
        $run                 = new self;
        $run->id_campaign    = (int) $campaign->id;
        $run->id_user        = (int) $campaign->id_user;
        $run->status         = $status;
        $run->started_at     = date('Y-m-d H:i:s');
        $run->last_error     = '';
        $run->save();
        return $run;
    }

    public function isDispatchable()
    {
        return in_array($this->status, ['queued', 'running'], true);
    }
}
