<?php

namespace humhub\modules\gallery_plus\widgets;

use humhub\modules\content\widgets\stream\WallStreamEntryWidget;

/**
 * Minimal wall entry used when a gallery content is rendered by an activity.
 */
class GalleryWallEntry extends WallStreamEntryWidget
{
    protected function renderContent()
    {
        return $this->render('gallery-wall-entry', [
            'gallery' => $this->model,
        ]);
    }
}
