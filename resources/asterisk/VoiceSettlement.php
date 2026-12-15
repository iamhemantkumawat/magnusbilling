<?php
/** Serialize answered and failed outcomes on the same attempt. The CDR trigger owns credit. */
final class VoiceSettlement
{
    public static function answer(PDO $db, $calc, $call, $token, $campaign)
    {
        $db->beginTransaction();
        try {
            $claim = $db->prepare("UPDATE pkg_campaign_run_contact SET state='answered'
                WHERE token=? AND run_id=? AND user_id=? AND state='active'");
            $claim->execute([$token, $calc->id_campaign_run, $call->id_user]);
            if ($claim->rowCount() !== 1) {
                $db->rollBack();
                return false;
            }
            if ($calc->sessiontime > 1 && !empty($campaign->enable_max_call)
                && $calc->sessiontime >= $campaign->nb_callmade) {
                $counter = $db->prepare("UPDATE pkg_campaign SET status=IF(secondusedreal<=1,0,status),
                    secondusedreal=GREATEST(secondusedreal-1,0) WHERE id=?");
                $counter->execute([$campaign->id]);
            }
            $cdr = $calc->saveCDR($db, $call, true);
            // Read back the exact CDR, including any reseller charge resolved by Magnus.
            $cost = $db->prepare("SELECT CAST(IF(sessionbill>0,IF(agent_bill>0,agent_bill,sessionbill),0)
                AS DECIMAL(18,6)) FROM pkg_cdr WHERE id=? AND id_campaign_run=? AND id_user=?
                AND id_campaign=? AND sipiax=5 AND uniqueid=?");
            $cost->execute([$cdr,$calc->id_campaign_run,$call->id_user,$campaign->id,$call->uniqueid]);
            $amount = $cost->fetchColumn();
            if ($amount === false) {
                throw new RuntimeException('Missing campaign CDR');
            }
            $post = $db->prepare("UPDATE pkg_campaign_run SET voice_spent=voice_spent+?
                WHERE id=? AND id_user=? AND id_campaign=?");
            if (!$post->execute([$amount,$calc->id_campaign_run,$call->id_user,$campaign->id])
                || ((float)$amount > 0 && $post->rowCount() !== 1)) {
                throw new RuntimeException('Unable to post campaign charge');
            }
            $db->commit();
            return true;
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }
}
