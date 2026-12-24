<?php
require dirname(__DIR__) . '/protected/components/ApiAccess.php';

$count = 0;
function expectRight($module, $action, $grants, $expected, $extra = [], $path = null)
{
    global $count;
    $post = $extra + ['module' => $module, 'action' => $action];
    $actual = ApiAccess::allowsAction($module, $path ?? "$module/$action", $post, $grants);
    if ($actual !== $expected) {
        throw new RuntimeException("Unexpected API decision for $module/$action [$grants]");
    }
    ++$count;
}

$matrix = [
    'campaign' => [
        'r' => ['runHistory', 'runDetails', 'runStatus', 'concurrencyLimit', 'voiceOptions', 'previewSpeech'],
        'u' => ['quickPreview', 'testCampaign', 'startCampaign', 'pauseCampaign', 'resumeCampaign', 'stopCampaign', 'voiceTts'],
        'c' => ['quick'],
    ],
    'ivr' => ['r' => ['previewSpeech']],
    'sip' => ['r' => ['registrationDefaults']],
];
foreach ($matrix as $module => $groups) {
    foreach ($groups as $right => $actions) {
        foreach ($actions as $action) {
            foreach (['', 'r', 'c', 'u', 'd', 'r,c,u,d'] as $grants) {
                expectRight($module, $action, $grants, strpos($grants, $right) !== false);
            }
            expectRight($module, $action, 'rcud', false, ['module' => 'other']);
            expectRight($module, $action, 'rcud', false, ['action' => 'read']);
        }
    }
}
foreach (['startCampaign', 'quickPreview'] as $action) {
    expectRight('campaign', $action, 'u', false, ['run_csv' => 'sample']);
    expectRight('campaign', $action, 'c,u', true, ['run_csv' => 'sample']);
    expectRight('campaign', $action, 'u', false, ['run_phonebook' => 4]);
    expectRight('campaign', $action, 'ru', true, ['run_phonebook' => 4]);
}
expectRight('campaign', 'save', 'c', true, ['id' => '0']);
expectRight('campaign', 'save', 'u', true, ['id' => '3']);
expectRight('campaign', 'save', 'c', false, ['id' => '3']);
expectRight('sip', 'read', 'r', true);
expectRight('campaign', 'destroy', 'd', true);
expectRight('campaign', 'unknown', 'rcud', false);
expectRight('campaign', 'runHistory', 'r', false, ['action' => []]);
expectRight('user', 'startCampaign', 'rcud', false);
expectRight('campaign', 'save', 'c', false, ['rows' => '{"id":7}']);
expectRight('campaign', 'save', 'u', true, ['rows' => '{"id":7}']);
expectRight('campaign', 'save', 'u', false, ['rows' => '{"id":7}', 'id' => 7]);
expectRight('campaign', 'save', 'c', false, ['filter' => '[]']);
expectRight('user', 'resendActivationEmail', 'r', false);
expectRight('did', 'buy', 'r', false);
echo "$count API permission tests passed\n";
