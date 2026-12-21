<?php
/**
 * Modelo para a tabela "Campaign".
 * =======================================
 * ###################################
 * MagnusBilling
 *
 * @package MagnusBilling
 * @author Adilson Leffa Magnus.
 * @copyright Copyright (C) 2005 - 2023 MagnusSolution. All rights reserved.
 * ###################################
 *
 * This software is released under the terms of the GNU Lesser General Public License v3
 * A copy of which is available from http://www.gnu.org/copyleft/lesser.html
 *
 * Please submit bug reports, patches, etc to https://github.com/magnusbilling/mbilling/issues
 * =======================================
 * Magnusbilling.com <info@magnusbilling.com>
 * 28/10/2012
 */

class Campaign extends Model
{
    protected $_module = 'campaign';
    public $id_phonebook;
    public $callsPlaced;
    public $callsringing;
    public $callsInTransfer;
    public $callsTransfered;
    public $callsTotalNumbers;
    public $callsDialedtoday;
    public $callsRemaningToDial;

    /**
     * Retorna a classe estatica da model.
     * @return Prefix classe estatica da model.
     */
    public static function model($className = __CLASS__)
    {
        return parent::model($className);
    }

    /**
     * @return nome da tabela.
     */
    public function tableName()
    {
        return 'pkg_campaign';
    }

    /**
     * @return nome da(s) chave(s) primaria(s).
     */
    public function primaryKey()
    {
        return 'id';
    }

    // Multipart campaign forms may submit the visible combo label.
    public static function normalizeVoicePreset($value)
    {
        if ($value === null) return null;
        if (!is_string($value)) return 'invalid';
        $value = trim($value);
        $labels = [
            'Use system voice'=>'', 'null'=>'', 'undefined'=>'',
            'English (US)'=>'en-US', 'English (UK)'=>'en-GB',
            'English (India)'=>'en-IN', 'English (Australia)'=>'en-AU',
            'Hindi (India)'=>'hi-IN', 'Italian'=>'it-IT', 'Spanish (Spain)'=>'es-ES',
            'German'=>'de-DE', 'Portuguese (Brazil)'=>'pt-BR',
            'Portuguese (Portugal)'=>'pt-PT', 'Turkish'=>'tr-TR',
        ];
        return $labels[$value] ?? $value;
    }

    /**
     * @return array validacao dos campos da model.
     */
    public function rules()
    {
        $rules = [
            ['name, id_user', 'required'],
            ['voice_concurrency','numerical','integerOnly'=>true,'min'=>1,'max'=>65535,'allowEmpty'=>false],
            ['voice_preset','filter','filter'=>[self::class,'normalizeVoicePreset']],
            ['voice_preset','match','pattern'=>'/^(en-(US|GB|IN|AU)|hi-IN|it-IT|es-ES|de-DE|pt-(BR|PT)|tr-TR)$/D','allowEmpty'=>true],
            ['voice_flow','length','max'=>12000],
            ['voice_audio_key','match','pattern'=>'/^[0-9]?$/D','allowEmpty'=>true,'message'=>'Leave Key for Audio 2 blank or select one digit from 0 to 9.'],
            ['voice_budget','match','pattern'=>'/^[0-9]{1,12}([.][0-9]{1,6})?$/D'],
            ['voice_sip_id','numerical','integerOnly'=>true,'min'=>0],
            ['voice_mode','in','range'=>['manual','always','scheduled']],
            ['voice_retries','numerical','integerOnly'=>true,'min'=>0,'max'=>5],
            ['voice_interval','numerical','integerOnly'=>true,'min'=>1,'max'=>1440],
            ['id_user, digit_authorize, id_plan,restrict_phone, secondusedreal, enable_max_call, nb_callmade, type, monday, tuesday, wednesday, thursday, friday, saturday, sunday, status, frequency, auto_reprocess, max_frequency', 'numerical', 'integerOnly' => true],
            ['name, audio, audio_2,record_call, callerid', 'length', 'max' => 100],
            ['startingdate, expirationdate', 'length', 'max' => 50],
            ['daily_start_time, daily_stop_time', 'length', 'max' => 8],
            ['forward_number', 'length', 'max' => 160],
            ['description', 'length', 'max' => 300],
            ['whatsapp_template_name', 'length', 'max' => 512],
            ['whatsapp_template_language', 'length', 'max' => 20],
            ['tts_audio,tts_audio2,asr_audio,asr_options', 'length', 'max' => 200],
            ['from', 'length', 'max' => 20],
        ];
        return $this->getExtraField($rules);
    }

    /**
     * @return array regras de relacionamento.
     */
    public function relations()
    {
        return [
            'idUser' => [self::BELONGS_TO, 'User', 'id_user'],
            'idPlan' => [self::BELONGS_TO, 'Plan', 'id_plan'],
        ];
    }

    public function checkCampaignActive($id_campaign, $nbpage, $name_day)
    {
        $sql = "SELECT pkg_phonenumber.id as pkg_phonenumber_id, pkg_phonenumber.number, pkg_campaign.id as pkg_campaign_id, pkg_campaign.forward_number,
            pkg_user.id , pkg_user.id_plan, pkg_user.username, pkg_campaign.type, pkg_campaign.description, pkg_phonenumber.name, try, pkg_user.credit, restrict_phone , pkg_user.id_user AS id_agent
            FROM pkg_phonenumber , pkg_phonebook , pkg_campaign_phonebook, pkg_campaign, pkg_user
            WHERE pkg_phonenumber.id_phonebook = pkg_phonebook.id AND pkg_campaign_phonebook.id_phonebook = pkg_phonebook.id
            AND pkg_campaign_phonebook.id_campaign = pkg_campaign.id AND pkg_campaign.id_user = pkg_user.id AND pkg_campaign.status = 1
            AND pkg_campaign.startingdate <= '" . date('Y-m-d H:i:s') . "' AND pkg_campaign.expirationdate > '" . date('Y-m-d H:i:s') . "'
            AND pkg_campaign.$name_day = 1 AND  pkg_campaign.daily_start_time <= '" . date('H:i:s') . "'  AND pkg_campaign.daily_stop_time > '" . date('H:i:s') . "'
            AND pkg_phonenumber.status = 1  AND  pkg_phonenumber.creationdate < '" . date('Y-m-d H:i:s') . "' AND pkg_user.credit > 1
            AND pkg_campaign.id = :id_campaign  LIMIT 0, :nbpage";
        $command = Yii::app()->db->createCommand($sql);
        $command->bindValue(":id_campaign", $id_campaign, PDO::PARAM_INT);
        $command->bindValue(":nbpage", $nbpage, PDO::PARAM_INT);
        return $command->queryAll();
    }
}
