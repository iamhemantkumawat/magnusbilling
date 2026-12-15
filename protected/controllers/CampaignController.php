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

class CampaignController extends Controller
{
    public $attributeOrder     = 't.id DESC';
    public $nameModelRelated   = 'CampaignPhonebook';
    public $nameFkRelated      = 'id_campaign';
    public $nameOtherFkRelated = 'id_phonebook';
    public $extraValues        = ['idUser' => 'username', 'idPlan' => 'name'];
    private $uploaddir;

    public $fieldsInvisibleClient = [
        'id_user',
        'idCardusername',
        'enable_max_call',
        'nb_callmade',
        'secondusedreal',
    ];

    public function init()
    {

        $this->uploaddir = $this->magnusFilesDirectory . 'sounds/';

        $this->instanceModel        = new Campaign;
        $this->abstractModel        = Campaign::model();
        $this->abstractModelRelated = CampaignPhonebook::model();
        $this->titleReport          = Yii::t('zii', 'Campaign');
        parent::init();
    }

    private function ownCampaignLimit()
    {
        return (int)Yii::app()->db->createCommand('SELECT campaign_concurrency FROM pkg_user WHERE id=:id')
            ->queryScalar([':id'=>(int)Yii::app()->session['id_user']]);
    }

    public function actionConcurrencyLimit()
    {
        $this->checkActionAccess([], $this->instanceModel->getModule(), 'canRead');
        echo json_encode(['success'=>true, 'limit'=>$this->ownCampaignLimit()]);
    }

    public function beforeSave($values)
    {
        if (isset($values['voice_concurrency']) && Yii::app()->session['isClient']) {
            $limit = $this->ownCampaignLimit();
            if ((int)$values['voice_concurrency'] > $limit) {
                $this->sendError("Your account allows up to $limit simultaneous campaign calls.", [], 400);
            }
        }
        if (in_array($values['voice_mode'] ?? '', ['manual','always'], true) && (int)($values['type'] ?? 1) === 1) {
            $values['startingdate'] = date('Y-m-d 00:00:00');
            $values['expirationdate'] = '2037-12-31 23:59:59';
        }

        if (
            isset($values['type']) && (int) $values['type'] === 2 &&
            (! isset($values['whatsapp_template_name']) || trim($values['whatsapp_template_name']) === '')
        ) {
            echo json_encode([
                'success' => false,
                'rows'    => [],
                'errors'  => ['whatsapp_template_name' => [Yii::t('zii', 'WhatsApp template name is required')]],
            ]);
            exit;
        }

        if (Yii::app()->session['isClient']) {
            $values['id_plan'] = Yii::app()->session['id_plan'];

            if ($this->isNewRecord) {

                if ($values['frequency'] > $this->config['global']['campaign_user_limit']) {

                    echo json_encode([
                        'success' => false,
                        'rows'    => [],
                        'errors'  => ['frequency' => [Yii::t('zii', 'The call limit need be less than') . ' ', $this->config['global']['campaign_user_limit']]],
                    ]);
                    exit;
                }
            } else {
                $modelCampaign = Campaign::model()->findByPk((int) $values['id']);

                if ($values['frequency'] > $modelCampaign->max_frequency) {

                    echo json_encode([
                        'success' => false,
                        'rows'    => [],
                        'errors'  => ['frequency' => [Yii::t('zii', 'The call limit need be less than') . ' ', $modelCampaign->max_frequency]],
                    ]);
                    exit;
                }
            }
        }

        // Older cached clients submit the displayed hints as real values.
        if (($values['callerid'] ?? '') === 'Blank uses SIP Caller ID') {
            $values['callerid'] = '';
        }
        if (array_key_exists('voice_audio_key', $values)) {
            $key = trim((string)$values['voice_audio_key']);
            $values['voice_audio_key'] = in_array($key, ['', 'null', 'undefined', 'Blank for standard playback'], true) ? null : $key;
        }
        if (!empty($values['voice_flow']) && !is_string($values['voice_flow'])) {
            throw new CHttpException(400, 'Invalid menu');
        }
        if (!empty($values['voice_flow'])) {
            $flow = json_decode($values['voice_flow'], true);
            if (!is_array($flow) || count($flow)>100) {
                throw new CHttpException(400, 'Invalid menu');
            }
            $owner = Yii::app()->session['isClient'] ? (int)Yii::app()->session['id_user'] : (int)($values['id_user'] ?? 0);
            if (!empty($values['id'])) {
                $existing = $this->findAuthorizedCampaignForDispatch((int)$values['id']);
                if (!$existing) {
                    throw new CHttpException(403);
                }
                $owner = (int)$existing->id_user;
            }
            $targets = [];
            foreach ($flow as $path=>$action) {
                if (!preg_match('/^p[0-9]{0,8}$/D', $path) || !is_string($action) ||
                    !preg_match('/^(play:[1-9][0-9]{0,9}:[12]|(pjsip|ivr|queue):[1-9][0-9]{0,9}|end)$/D', $action) ||
                    ($path === 'p' && !str_starts_with($action, 'play:')) ||
                    (strlen($path)>2 && !str_starts_with($flow[substr($path,0,-1)] ?? '', 'play:'))) {
                    throw new CHttpException(400, 'Invalid key path or target');
                }
                if ($action === 'end' || isset($targets[$action])) {
                    continue;
                }
                [$kind,$id] = explode(':', $action);
                $table = ['play'=>'campaign','pjsip'=>'sip','queue'=>'queue','ivr'=>'ivr'][$kind];
                $active = $kind === 'pjsip' ? ' AND status=1' : '';
                if (!$owner || !Yii::app()->db->createCommand("SELECT id FROM pkg_$table WHERE id=:id AND id_user=:owner$active")
                    ->queryScalar([':id'=>$id, ':owner'=>$owner])) {
                    throw new CHttpException(400, 'Menu destination unavailable');
                }
                $targets[$action] = true;
            }
        }
        if (isset($values['type_0'])) {

            if ($values['type_0'] == 'undefined' || $values['type_0'] == '') {
                $values['forward_number'] = '';
            } elseif ($values['type_0'] === 'pjsip') {
                $values['forward_number'] = 'pjsip|' . (int)($values['id_sip_0'] ?? $values['id_pjsip_0'] ?? 0);
            } elseif (preg_match("/group|number|custom|hangup/", $values['type_0'])) {

                $values['forward_number'] = $values['type_0'] . '|' . $values['extension_0'];
            } else {
                $values['forward_number'] = $values['type_0'] . '|' . $values['id_' . $values['type_0'] . '_0'];
            }
        }

        //only allow edit max complet call, if campaign is inactive
        if ($values['status'] == 1 && ! $this->isNewRecord) {
            unset($values['secondusedreal']);
        }

        if (isset($_FILES["audio"]) && strlen($_FILES["audio"]["name"]) > 1) {
            $data            = explode('.', $_FILES["audio"]["name"]);
            $typefile        = array_pop($data);
            $values['audio'] = "idCampaign_" . $values['id'] . '.' . $typefile;
        }

        if (isset($_FILES["audio_2"]) && strlen($_FILES["audio_2"]["name"]) > 1) {
            $data              = explode('.', $_FILES["audio_2"]["name"]);
            $typefile          = array_pop($data);
            $values['audio_2'] = "idCampaign_" . $values['id'] . '_2.' . $typefile;
        }

        return $values;
    }

    public function afterSave($model, $values)
    {
        if (isset($_FILES["audio"]) && strlen($_FILES["audio"]["name"]) > 1) {
            if (file_exists($this->uploaddir . 'idCampaign_' . $model->id . '.wav')) {
                unlink($this->uploaddir . 'idCampaign_' . $model->id . '.wav');
            }
            $typefile = Util::validExtension($_FILES['audio']['tmp_name'], $_FILES["audio"]["name"], ['gsm', 'wav']);
            $uploadfile = $this->uploaddir . 'idCampaign_' . $model->id . '.' . $typefile;
            move_uploaded_file($_FILES["audio"]["tmp_name"], $uploadfile);
        }
        if (isset($_FILES["audio_2"]) && strlen($_FILES["audio_2"]["name"]) > 1) {
            if (file_exists($this->uploaddir . 'idCampaign_' . $model->id . '_2.wav')) {
                unlink($this->uploaddir . 'idCampaign_' . $model->id . '_2.wav');
            }
            $typefile = Util::validExtension($_FILES['audio_2']['tmp_name'], $_FILES["audio_2"]["name"], ['gsm', 'wav']);
            $uploadfile = $this->uploaddir . 'idCampaign_' . $model->id . '_2.' . $typefile;
            move_uploaded_file($_FILES["audio_2"]["tmp_name"], $uploadfile);
        }
    }

    public function setAttributesModels($attributes, $models)
    {

        $pkCount = is_array($attributes) || is_object($attributes) ? $attributes : [];
        for ($i = 0; $i < count($pkCount); $i++) {
            if (!empty($attributes[$i]['voice_sip_id'])) {
                $sip = Sip::model()->findByAttributes([
                    'id'=>(int)$attributes[$i]['voice_sip_id'], 'id_user'=>(int)$models[$i]->id_user,
                ]);
                $attributes[$i]['voice_sip_name'] = $sip ? $sip->name : '';
            }
            if (preg_match("/|/", $attributes[$i]['forward_number'])) {
                $itemOption               = explode("|", $attributes[$i]['forward_number']);
                $attributes[$i]['type_0'] = $itemOption[0];

                if (! isset($itemOption[1])) {
                    continue;
                }
                $type = $itemOption[0];

                if ($type == 'ivr' || $type == 'queue' || $type == 'pjsip') {
                    $attributes[$i]['id_' . $type . '_0'] = $itemOption[1];
                    $modelType                            = ucfirst($type);
                    if ($modelType == 'Pjsip') {
                        $type = 'sip';
                        $attributes[$i]['id_sip_0'] = (int)$itemOption[1];
                        $modelType = 'Sip';
                    }
                    $model                                = $modelType::model()->findByPk((int) $itemOption[1]);
                    if (isset($model->name)) {
                        $attributes[$i]['id_' . $type . '_0' . '_name'] = $model->name;
                    }
                } elseif (preg_match("/number|group|custom|hangup/", $itemOption[0])) {
                    $attributes[$i]['extension_0'] = $itemOption[1];
                }
            }
        }
        return $attributes;
    }

    public function getAttributesRequest()
    {
        $arrPost = array_key_exists($this->nameRoot, $_POST) ? json_decode($_POST[$this->nameRoot], true) : $_POST;

        /*permite salvar quando tem audio e extrafield*/
        $id_phonebook = [];
        foreach ($arrPost as $key => $value) {
            if ($key == 'id_phonebook_array') {
                if (isset($_POST['id_phonebook_array']) && strlen($value) > 0) {
                    $arrPost['id_phonebook'] = explode(",", $_POST['id_phonebook_array']);
                }
            }
        }

        return $arrPost;
    }

    public function afterDestroy($values)
    {
        $namePk = $this->abstractModel->primaryKey();
        if (array_key_exists(0, $values)) {
            foreach ($values as $value) {
                $id = $value[$namePk];

                //deleta os audios da enquete

                $uploadfile = $this->uploaddir . 'idCampaign_' . $id . '.gsm';
                if (file_exists($uploadfile)) {
                    unlink($uploadfile);
                }
            }
        } else {
            $id = $values[$namePk];
            //deleta os audios da enquete

            $uploadfile = $this->uploaddir . 'idCampaign_' . $id . '.gsm';
            if (file_exists($uploadfile)) {
                unlink($uploadfile);
            }
        }
    }

    public function actionQuick()
    {

        $creationdate = $_POST['startingdate'] . ' ' . $_POST['startingtime'];

        $modelUser = User::model()->findByPk((int) Yii::app()->session['id_user']);

        $name        = $modelUser->username . '_' . $creationdate;
        $description = isset($_POST['sms_text']) ? $_POST['sms_text'] : false;

        $type = $_POST['type'] == 'CALL' ? 1 : 0;

        $modelCampaign                   = $this->instanceModel;
        $modelCampaign->name             = $name;
        $modelCampaign->startingdate     = $creationdate;
        $modelCampaign->expirationdate   = '2030-01-01 00:00:00';
        $modelCampaign->id_user          = $modelUser->id;
        $modelCampaign->id_plan          = $modelUser->id_plan;
        $modelCampaign->type             = $type;
        $modelCampaign->description      = $description;
        $modelCampaign->frequency        = 10;
        $modelCampaign->max_frequency    = 10;
        $modelCampaign->daily_start_time = $_POST['startingtime'];
        $modelCampaign->save();

        if (count($modelCampaign->getErrors())) {
            echo json_encode([
                $this->nameSuccess => true,
                $this->nameMsg     => print_r($modelCampaign->getErrors(), true),
            ]);
            exit;
        }

        $id_campaign = $modelCampaign->id;

        $modelPhoneBook          = new PhoneBook();
        $modelPhoneBook->id_user = $modelUser->id;
        $modelPhoneBook->name    = $name;
        $modelPhoneBook->status  = 1;
        $modelPhoneBook->save();
        $id_phonebook = $modelPhoneBook->id;

        $modelCampaignPhonebook               = new CampaignPhonebook();
        $modelCampaignPhonebook->id_campaign  = $id_campaign;
        $modelCampaignPhonebook->id_phonebook = $id_phonebook;
        $modelCampaignPhonebook->save();

        if ($type == 1) {
            $audio                = $this->uploaddir . "idCampaign_" . $id_campaign;
            $modelCampaign->audio = $audio;
            $modelCampaign->save();
        }

        if (isset($_FILES['audio_path']['tmp_name']) && strlen($_FILES['audio_path']['tmp_name']) > 3) {

            //import audio torpedo
            if (file_exists($this->uploaddir . 'idCampaign_' . $id_campaign . '.wav')) {
                unlink($this->uploaddir . 'idCampaign_' . $id_campaign . '.wav');
            }
            $typefile = Util::validExtension($_FILES['audio_path']['tmp_name'], $_FILES["audio_path"]["name"], ['gsm', 'wav']);
            $uploadfile = $this->uploaddir . 'idCampaign_' . $id_campaign . '.' . $typefile;
            move_uploaded_file($_FILES["audio_path"]["tmp_name"], $uploadfile);
        }

        if (isset($_FILES['csv_path']['tmp_name']) && strlen($_FILES['csv_path']['tmp_name']) > 3) {
            $interpreter      = new CSVInterpreter($_FILES['csv_path']['tmp_name']);
            $array            = $interpreter->toArray();
            $additionalParams = [['key' => 'id_phonebook', 'value' => $id_phonebook], ['key' => 'creationdate', 'value' => $creationdate]];
            $errors           = [];
            if ($array) {
                $instanceModel = new PhoneNumber;
                $recorder      = new CSVActiveRecorder($array, $instanceModel, $additionalParams);
                if ($recorder->save());
                $errors = $recorder->getErrors();
            } else {
                $errors = $interpreter->getErrors();
            }

            echo json_encode([
                $this->nameSuccess => count($errors) > 0 ? false : true,
                $this->nameMsg     => count($errors) > 0 ? implode(',', $errors) : $this->msgSuccess,
            ]);

            exit;
        }

        if (isset($_POST['numbers']) && $_POST['numbers'] != '') {
            $numbers = explode("\n", $_POST['numbers']);

            foreach ($numbers as $key => $number) {

                $modelPhoneNumber               = new PhoneNumber();
                $modelPhoneNumber->id_phonebook = $id_phonebook;
                $modelPhoneNumber->number       = $number;
                $modelPhoneNumber->creationdate = $creationdate;
                $modelPhoneNumber->save();
            }
        }
        echo json_encode([
            $this->nameSuccess => $this->success,
            $this->nameMsg     => $this->msg,
        ]);
    }

    public function actionTestCampaign()
    {
        $this->checkActionAccess([], $this->instanceModel->getModule(), 'canUpdate');

        $idCampaign = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $campaign   = $idCampaign > 0 ? $this->findAuthorizedCampaignForDispatch($idCampaign) : null;

        if (! isset($campaign->id)) {
            header('HTTP/1.0 404 Not Found');
            echo json_encode([
                $this->nameSuccess => false,
                $this->nameMsg     => Yii::t('zii', 'Select a saved campaign before starting the dispatch.'),
            ]);
            return;
        }

        if ((int) $campaign->type === 0) {
            Yii::import('application.commands.SmsCommand');
            ob_start();
            $campaignCommand = new SmsCommand('sms', new CConsoleCommandRunner());
            $result           = $campaignCommand->run([$idCampaign]);
            $message          = trim(ob_get_clean());
            $exitCode         = is_int($result) ? $result : 0;

            echo json_encode([
                $this->nameSuccess => $exitCode === 0,
                $this->nameMsg     => $exitCode === 0
                ? ($message !== '' ? $message : Yii::t('zii', 'The campaign was processed successfully.'))
                : ($message !== '' ? $message : Yii::t('zii', 'The campaign could not be processed. Review its settings and try again.')),
            ]);
            return;
        }

        $ready = CampaignQueue::open($campaign, time());
        $this->campaignResponse($ready, $ready
            ? 'Schedule and frequency are valid. No voice calls were queued.'
            : 'Check voice type, status, frequency and schedule. No calls were queued.');
    }

    public function actionStartCampaign()
    {
        $this->checkActionAccess([], $this->instanceModel->getModule(), 'canUpdate');

        $idCampaign = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $campaign   = $idCampaign > 0 ? $this->findAuthorizedCampaignForDispatch($idCampaign) : null;

        if (! isset($campaign->id)) {
            $this->campaignResponse(false, Yii::t('zii', 'Select a saved campaign before starting the dispatch.'), 404);
            return;
        }

        $this->dispatchCampaign($campaign);
    }

    public function actionPauseCampaign()
    {
        $this->updateCampaignRunStatus('paused');
    }

    public function actionResumeCampaign()
    {
        $this->updateCampaignRunStatus('running');
    }

    public function actionStopCampaign()
    {
        $this->updateCampaignRunStatus('stopped');
    }

    private function voiceRoot()
    {
        return Yii::app()->session['isAdmin'] && (int)Yii::app()->session['id_user'] === 1;
    }

    public function actionVoiceOptions()
    {
        $this->checkActionAccess([], $this->instanceModel->getModule(), 'canRead');
        $session = Yii::app()->session;
        $owner = (int)$session['id_user'];
        if (!$session['isClient']) {
            $owner = (int)($_POST['owner'] ?? 0);
            if (!$this->voiceRoot()) {
                $campaign = $this->findAuthorizedCampaignForDispatch((int)($_POST['campaign'] ?? 0));
                $owner = (int)($campaign->id_user ?? 0);
            }
        }
        $options = ['play'=>[], 'pjsip'=>[], 'queue'=>[], 'ivr'=>[]];
        if ($owner > 0) {
            foreach (['play'=>'campaign','pjsip'=>'sip','queue'=>'queue','ivr'=>'ivr'] as $kind=>$table) {
                $where = $kind === 'pjsip' ? ' AND status=1' : '';
                $rows = Yii::app()->db->createCommand("SELECT id,name FROM pkg_$table WHERE id_user=:owner$where ORDER BY name")
                    ->queryAll(true, [':owner'=>$owner]);
                foreach ($rows as $row) {
                    if ($kind !== 'play') {
                        $options[$kind][] = [(string)$row['id'], $row['name']];
                        continue;
                    }
                    foreach (['1'=>'','2'=>'_2'] as $slot=>$suffix) {
                        $path = $this->uploaddir . 'idCampaign_' . $row['id'] . $suffix;
                        if (is_file($path.'.wav') || is_file($path.'.gsm')) {
                            $options['play'][] = [$row['id'].':'.$slot, $row['name'].' · Audio '.$slot];
                        }
                    }
                }
            }
        }
        $tts = $this->voiceRoot() ? Yii::app()->db->createCommand('SELECT engine,voice,model FROM pkg_voice_tts WHERE id=1')->queryRow() : null;
        echo json_encode(['success'=>true,'options'=>$options,'root'=>$this->voiceRoot(),'tts'=>$tts]);
    }

    public function actionPreviewSpeech()
    {
        $this->checkActionAccess([], $this->instanceModel->getModule(), 'canRead');
        $text = trim((string)($_POST['text'] ?? ''));
        $cfg = Yii::app()->db->createCommand('SELECT engine,voice FROM pkg_voice_tts WHERE id=1')->queryRow();
        $engine = $this->voiceRoot() && !empty($_POST['engine']) ? $_POST['engine'] : ($cfg['engine'] ?? '');
        if (!in_array($engine,['local','gtts'],true) || !$text || mb_strlen($text)>200) {
            throw new CHttpException(400, 'Select a supported preview engine and enter up to 200 characters.');
        }
        require_once dirname(__DIR__,2).'/resources/asterisk/CampaignSpeech.php';
        $preset = ($_POST['preset'] ?? '') ?: ($cfg['engine']==='gtts' ? $cfg['voice'] : 'en-US');
        if ($engine==='gtts' && !CampaignSpeech::valid($preset)) throw new CHttpException(400,'Invalid preset');
        try {
            $file = CampaignSpeech::render(str_replace('%name%', 'Alex', $text), $engine==='gtts' ? $preset : '', true);
        } catch (RuntimeException $e) {
            throw new CHttpException(503,'Speech preview unavailable');
        }
        header('Cache-Control: no-store');
        echo json_encode(['audio'=>base64_encode(file_get_contents($file.'.wav'))]);
    }

    public function actionVoiceTts()
    {
        if (!$this->voiceRoot() || !Yii::app()->request->isPostRequest) {
            throw new CHttpException(403);
        }
        $engine = (string)($_POST['engine'] ?? '');
        $voice = trim((string)($_POST['voice'] ?? ''));
        $model = trim((string)($_POST['model'] ?? ''));
        if ($engine === 'gtts') {
            require_once dirname(__DIR__,2).'/resources/asterisk/CampaignSpeech.php';
            $voice = (string)($_POST['preset'] ?? '');
            if (!CampaignSpeech::valid($voice)) throw new CHttpException(400,'Invalid preset');
            $model = '';
        }
        if (!in_array($engine, ['default','local','gtts','elevenlabs'], true) ||
            !preg_match('/^(?:[a-zA-Z0-9_-]{10,40})?$/D', $voice) ||
            !preg_match('/^(?:[a-zA-Z0-9_-]{3,40})?$/D', $model)) {
            throw new CHttpException(400, 'Invalid speech settings');
        }
        Yii::app()->db->createCommand('REPLACE INTO pkg_voice_tts (id,engine,voice,model) VALUES (1,:engine,:voice,:model)')
            ->execute([':engine'=>$engine, ':voice'=>$voice, ':model'=>$model]);
        echo json_encode(['success'=>true]);
    }

    public function actionRunHistory()
    {
        $this->checkActionAccess([], $this->instanceModel->getModule(), 'canRead');
        $params = [];
        $condition = '1=1';
        if (!empty($_POST['id'])) {
            $condition = 't.id=:campaign';
            $params[':campaign'] = (int)$_POST['id'];
        }
        $this->scopeCampaignOwner($condition, $params);
        $offset = max(0, (int)($_POST['offset'] ?? 0));
        $sql = "SELECT t.name campaign,u.username,r.id,r.started_at,r.status,r.total_numbers,r.queued_count,r.active_count,
            r.answered_count,r.failed_count,r.remaining_count,r.retry_count,r.voice_spent,
            (SELECT COUNT(*) FROM pkg_cdr_failed f WHERE f.id_campaign_run=r.id AND f.id_user=r.id_user
                AND f.id_campaign=r.id_campaign AND f.sipiax=5) failed_attempts,
            (SELECT COUNT(*) FROM pkg_campaign_report p WHERE p.id_campaign_run=r.id AND p.id_user=r.id_user
                AND p.id_campaign=r.id_campaign AND (p.prompt_key IS NOT NULL OR p.followup_key IS NOT NULL
                OR p.key_path<>'')) responses,
            (SELECT COUNT(*) FROM pkg_campaign_report p WHERE p.id_campaign_run=r.id AND p.id_user=r.id_user
                AND p.id_campaign=r.id_campaign AND p.route_type IS NOT NULL) routed
            FROM pkg_campaign_run r JOIN pkg_campaign t ON t.id=r.id_campaign AND t.id_user=r.id_user
            JOIN pkg_user u ON u.id=r.id_user WHERE $condition
            ORDER BY r.id DESC LIMIT 26 OFFSET $offset";
        $rows = Yii::app()->db->createCommand($sql)->queryAll(true, $params);
        echo json_encode(['success'=>true, 'more'=>count($rows)>25, 'rows'=>array_slice($rows,0,25)]);
    }

    public function actionRunDetails()
    {
        $this->checkActionAccess([], $this->instanceModel->getModule(), 'canRead');
        $session = Yii::app()->session;
        $mode = (string)($_POST['mode'] ?? 'all');
        $offset = max(0, (int)($_POST['offset'] ?? 0));
        $admin = $session['isAdmin'] && !$session['isAgent'] && !$session['isClient'];
        $columns = $admin ? 'u.username,c.name AS campaign,t.trunkcode AS trunk,' : '';
        $joins = $admin ? 'JOIN pkg_user u ON u.id=j.user_id LEFT JOIN pkg_trunk t ON t.id=j.voice_trunk' : '';
        if ($mode === 'network' && $admin) {
            $scope = "j.state='active'";
            $params = [];
            if ($session['adminLimitUsers']) {
                $scope .= ' AND u.id_group IN (SELECT id_group FROM pkg_group_user_group WHERE id_group_user=:grp)';
                $params[':grp'] = (int)$session['id_group'];
            }
        } else {
            $run = CampaignRun::model()->findByPk((int)($_POST['id_run'] ?? 0));
            $campaign = $run ? $this->findAuthorizedCampaignForDispatch($run->id_campaign) : null;
            if (!$campaign || (int)$campaign->id_user !== (int)$run->id_user) {
                $this->campaignResponse(false, 'Run unavailable', 404);
                return;
            }
            $params = [':run'=>$run->id, ':owner'=>$run->id_user, ':campaign'=>$campaign->id];
            $filters = ['all'=>'1=1','active'=>"j.state='active'", 'live'=>"j.state='active'",
                'failed'=>"j.state='failed'", 'answered'=>"j.state='answered'", 'pending'=>"j.state='pending'",
                'routes'=>'p.route_type IS NOT NULL','one'=>"(p.prompt_key='1' OR p.followup_key='1' OR p.key_path LIKE '%1%')",
                'responses'=>"(p.prompt_key IS NOT NULL OR p.followup_key IS NOT NULL OR p.key_path<>'')"];
            $scope = 'j.run_id=:run AND j.user_id=:owner AND r.id_campaign=:campaign AND ' .
                ($filters[$mode === 'keys' ? 'responses' : $mode] ?? '1=0');
        }
        $sql = "SELECT $columns j.user_id owner,p.live_uid,j.destination,j.state,j.attempts,j.dispatched attempted,
                p.key_path,p.prompt_key,p.followup_key,
                CASE WHEN j.state<>'active' THEN j.state
                    WHEN p.route_result='IVR_ENTERED' THEN 'In IVR'
                    WHEN p.route_type='queue' AND p.route_result='ROUTING' THEN 'Queue requested'
                    WHEN p.route_result IN ('REQUESTED','ROUTING') THEN 'Transferring'
                    WHEN p.route_result IS NOT NULL THEN 'Finishing'
                    WHEN p.status IN (3,4,7) OR p.live_uid IS NOT NULL THEN 'Answered'
                    ELSE 'Dialing' END stage,
                COALESCE(NULLIF(p.key_path,''), CONCAT_WS('',p.prompt_key,p.followup_key)) digits,
                p.route_type, p.route_result,
                CASE WHEN p.route_type IS NOT NULL THEN COALESCE(s.name,q.name,i.name,'Unavailable') END target_name,
                CASE
                    WHEN p.route_result IN ('ANSWER','ANSWERED') THEN 'Answered'
                    WHEN p.route_result='BUSY' THEN 'Busy'
                    WHEN p.route_result='NOANSWER' THEN 'No answer'
                    WHEN p.route_result='IVR_ENTERED' THEN 'IVR reached'
                    WHEN p.route_result IN ('REQUESTED','ROUTING') AND j.state='active' THEN 'In progress'
                    WHEN p.route_result IN ('REQUESTED','ROUTING','UNKNOWN') THEN 'Unconfirmed'
                    WHEN p.route_result IS NOT NULL THEN 'Failed'
                END outcome
                FROM pkg_campaign_run_contact j JOIN pkg_campaign_run r ON r.id=j.run_id
                JOIN pkg_campaign c ON c.id=r.id_campaign AND c.id_user=r.id_user AND r.id_user=j.user_id
                $joins
                LEFT JOIN pkg_campaign_report p ON p.id=(SELECT MAX(x.id) FROM pkg_campaign_report x
                    WHERE x.id_campaign_run=j.run_id AND x.id_phonenumber=j.phone_id
                    AND x.id_user=j.user_id AND x.id_campaign=r.id_campaign)
                LEFT JOIN pkg_sip s ON p.route_type='pjsip' AND s.id=p.route_id AND s.id_user=j.user_id
                LEFT JOIN pkg_queue q ON p.route_type='queue' AND q.id=p.route_id AND q.id_user=j.user_id
                LEFT JOIN pkg_ivr i ON p.route_type='ivr' AND i.id=p.route_id AND i.id_user=j.user_id
                WHERE $scope
                ORDER BY (j.state='active') DESC,j.dispatched DESC,j.id DESC";
        $rows = Yii::app()->db->createCommand($sql . " LIMIT 51 OFFSET " . $offset)->queryAll(true, $params);
        CampaignLive::enrich($rows);
        echo json_encode(['success'=>true, 'more'=>count($rows)>50, 'rows'=>array_slice($rows,0,50)]);
    }

    public function actionRunStatus()
    {
        $this->checkActionAccess([], $this->instanceModel->getModule(), 'canRead');
        $idRun = isset($_POST['id_run']) ? (int) $_POST['id_run'] : 0;
        $run   = $idRun > 0 ? CampaignRun::model()->findByPk($idRun) : null;

        $campaign = isset($run->id) ? $this->findAuthorizedCampaignForDispatch((int) $run->id_campaign) : null;
        if (! isset($run->id) || ! isset($campaign->id) || (int)$campaign->id_user !== (int)$run->id_user) {
            $this->campaignResponse(false, Yii::t('zii', 'Campaign run not found.'), 404);
            return;
        }

        echo json_encode([
            $this->nameSuccess => true,
            'run'              => $run->attributes,
        ]);
    }

    private function quickContacts()
    {
        $this->checkActionAccess([], (new PhoneBook())->getModule(), 'canCreate');
        $this->checkActionAccess([], (new PhoneNumber())->getModule(), 'canCreate');
        $csv = $_POST['run_csv'];
        if (!is_string($csv) || strlen($csv) > 524288 || !preg_match('//u', $csv) || isset($_POST['run_phonebook'])) {
            throw new DomainException('Choose one UTF-8 CSV file up to 512 KB.');
        }
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $csv));
        rewind($stream);
        $rows = [];
        $line = 0;
        while (($fields = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $line++;
            if ($fields === [null]) continue;
            $number = trim($fields[0]);
            $name = trim($fields[1] ?? '');
            if ($line === 1 && in_array(strtolower($number), ['number','phone','phonenumber'], true)
                && count($fields) <= 2 && in_array(strtolower($name), ['', 'name'], true)) continue;
            if (count($fields) > 2 || !preg_match('/^\+?[1-9][0-9]{6,14}$/D', $number)
                || !preg_match('/^[^[:cntrl:]]{0,40}$/uD', $name) || preg_match('/^[=+@-]/', $name)) {
                throw new DomainException("Check CSV row $line. Use number,name with a country code and a name up to 40 characters.");
            }
            $number = ltrim($number, '+');
            $rows[$number] = compact('number','name');
            if (count($rows) > 10000) throw new DomainException('Use at most 10,000 contacts per file.');
        }
        fclose($stream);
        if (!$rows) throw new DomainException('No contacts found.');
        return array_values($rows);
    }

    public function actionQuickPreview()
    {
        $this->checkActionAccess([], $this->instanceModel->getModule(), 'canUpdate');
        $campaign = $this->findAuthorizedCampaignForDispatch((int)($_POST['id'] ?? 0));
        try {
            if (!$campaign || (int)$campaign->type !== 1) throw new DomainException('Select a saved voice campaign.');
            if (isset($_POST['run_csv'])) {
                $rows = $this->quickContacts();
                $total = count($rows);
            } else {
                $this->checkActionAccess([], (new PhoneNumber())->getModule(), 'canRead');
                $q = new CampaignQueue(Yii::app()->db->getPdoInstance());
                $book = (int)($_POST['run_phonebook'] ?? 0);
                $from = " FROM pkg_phonenumber p JOIN pkg_phonebook b ON p.id_phonebook=b.id
                    WHERE b.id=? AND b.id_user=? AND b.status=1 AND p.status=1 AND p.voice_consent=1";
                $total = $q->sql("SELECT COUNT(*)".$from, $book, $campaign->id_user)->fetchColumn();
                if (!$total) throw new DomainException('No active, consented contacts for this campaign owner.');
                $rows = $q->sql("SELECT p.number,p.name".$from." ORDER BY p.id LIMIT 100", $book, $campaign->id_user)->fetchAll(PDO::FETCH_ASSOC);
            }
            echo json_encode(['success'=>true,'total'=>(int)$total,'rows'=>array_slice($rows,0,100)]);
        } catch (DomainException $e) {
            $this->campaignResponse(false, $e->getMessage(), 400);
        }
    }

    protected function dispatchCampaign($campaign)
    {
        if ((int) $campaign->type !== 1) {
            $this->campaignResponse(false, Yii::t('zii', 'Only voice campaigns can be started from this control.'), 400);
            return;
        }

        $queue = new CampaignQueue(Yii::app()->db->getPdoInstance());
        try {
            $book = null;
            $contacts = null;
            if (isset($_POST['run_csv'])) {
                if (($_POST['confirm_consent'] ?? '') !== '1') throw new DomainException('Confirm voice consent first.');
                $contacts = $this->quickContacts();
            }
            if (isset($_POST['run_phonebook'])) {
                $book = filter_var($_POST['run_phonebook'], FILTER_VALIDATE_INT);
                if (!$book || $book<1) throw new DomainException('Choose a phonebook.');
            }
            $id = $queue->locked(function () use ($queue, $campaign, $book, $contacts) {
                return $queue->start($campaign, false, $book, $contacts);
            });
            $this->campaignResponse(true, 'Queued for the next scheduler tick.', 200, CampaignRun::model()->findByPk($id));
        } catch (DomainException $e) {
            $this->campaignResponse(false, $e->getMessage(), 409);
        }
    }

    protected function updateCampaignRunStatus($status)
    {
        $this->checkActionAccess([], $this->instanceModel->getModule(), 'canUpdate');
        $idRun = isset($_POST['id_run']) ? (int) $_POST['id_run'] : 0;
        $run   = $idRun > 0 ? CampaignRun::model()->findByPk($idRun) : null;

        $campaign = isset($run->id) ? $this->findAuthorizedCampaignForDispatch((int) $run->id_campaign) : null;
        if (! isset($run->id) || ! isset($campaign->id) || (int)$campaign->id_user !== (int)$run->id_user) {
            $this->campaignResponse(false, Yii::t('zii', 'Campaign run not found.'), 404);
            return;
        }

        $queue = new CampaignQueue(Yii::app()->db->getPdoInstance());
        $updated = $queue->locked(function () use ($queue, $run, $status) {
            return $queue->transition($run->id, $status);
        });
        $run->refresh();
        if (!$updated) {
            $this->campaignResponse(false, 'Run changed. Refresh the dashboard.', 409);
            return;
        }

        $this->campaignResponse(true, Yii::t('zii', 'Campaign run updated.'), 200, $run);
    }

    protected function campaignResponse($success, $message, $httpCode = 200, $run = null)
    {
        if ($httpCode !== 200) {
            header('HTTP/1.0 ' . $httpCode);
        }
        $response = [
            $this->nameSuccess => $success,
            $this->nameMsg     => $message,
        ];
        if ($run !== null) {
            $response['run'] = $run->attributes;
        }
        echo json_encode($response);
    }

    protected function findAuthorizedCampaignForDispatch($idCampaign)
    {
        $condition = 't.id = :campaignId';
        $params    = [':campaignId' => (int) $idCampaign];

        $this->scopeCampaignOwner($condition, $params);
        return Campaign::model()->find([
            'condition' => $condition,
            'params'    => $params,
        ]);
    }

    private function scopeCampaignOwner(&$condition, &$params)
    {
        if (Yii::app()->session['isClient']) {
            $condition .= ' AND t.id_user = :authenticatedUser';
            $params[':authenticatedUser'] = (int) Yii::app()->session['id_user'];
        } elseif (Yii::app()->session['isAgent']) {
            $condition .= ' AND t.id_user IN ('
                . 'SELECT id FROM pkg_user WHERE id_user = :authenticatedAgent)';
            $params[':authenticatedAgent'] = (int) Yii::app()->session['id_user'];
        } elseif (Yii::app()->session['isAdmin']) {
            if (Yii::app()->session['adminLimitUsers'] == true) {
                $condition .= ' AND t.id_user IN ('
                    . 'SELECT id FROM pkg_user WHERE id_group IN ('
                    . 'SELECT gug.id_group FROM pkg_group_user_group gug '
                    . 'WHERE gug.id_group_user = :authenticatedGroup))';
                $params[':authenticatedGroup'] = (int) Yii::app()->session['id_group'];
            }
        } else {
            $condition .= ' AND 1 = 0';
        }
    }
}
