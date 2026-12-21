<?php

namespace humhub\modules\gallery_plus\widgets;

use humhub\modules\content\widgets\stream\WallStreamEntryWidget;

/**
 * Minimal wall entry used when a gallery image content is rendered by an activity.
 */
class GalleryImageWallEntry extends WallStreamEntryWidget
{
    protected function renderContent()
    {
        return $this->render('gallery-image-wall-entry', [
            'image' => $this->model,
        ]);
    }
}
