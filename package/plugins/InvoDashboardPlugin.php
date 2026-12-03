<?php

use EvoDemo\Invo\Manager\DashboardWidget;

/**
 * The manager's dashboard shows what INVO's visitors sent through the contact
 * page, so the people editing the pages see the answers to them.
 */
Event::listen('evolution.OnManagerWelcomeHome', function (array $params) {
    $widgets = (array) ($params['widgets'] ?? []);
    $widget = DashboardWidget::make();
    if ($widget === null) {
        return null;
    }

    return serialize(array_merge($widgets, ['invo' => $widget]));
});
