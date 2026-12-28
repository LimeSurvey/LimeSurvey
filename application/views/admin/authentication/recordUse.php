<?php

/**
 * Registers the script that records the use of this page without a request, see AuthenticationTokenSimple::recordPageUse()
 */

$lifetime = (int) App()->getConfig('iSessionExpirationTime');
$options = [
    'url' => App()->createUrl('admin/authentication/sa/recordUse'),
    // Often enough for a short session, at most every five minutes
    'interval' => max(1, min(300, intdiv($lifetime > 0 ? $lifetime : 7200, 4))),
];
App()->getClientScript()->registerScript('recordUseOptions', 'window.LSRecordUseOptions = ' . json_encode($options) . ';', LSYii_ClientScript::POS_HEAD);
App()->getClientScript()->registerScriptFile(App()->getConfig('adminscripts') . 'recordUse.js', LSYii_ClientScript::POS_BEGIN);
