<?php

use MODX\Revolution\modSystemSetting;

/** @var array $options */
if ($options[xPDOTransport::PACKAGE_ACTION] === xPDOTransport::ACTION_UPGRADE) {
    /** @var xPDOTransport $transport */
    /** @var modSystemSetting $setting */
    foreach (['simplesearchplus.driver_class', 'simplesearch.driver_class'] as $settingKey) {
        $setting = $transport->xpdo->getObject(modSystemSetting::class, ['key' => $settingKey]);
        if ($setting && $setting->value === 'SimpleSearchDriverBasic') {
            $setting->set('value', '');
            $setting->save();
        }
    }
}

return true;
