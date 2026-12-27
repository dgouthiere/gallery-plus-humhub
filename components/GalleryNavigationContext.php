<?php

namespace humhub\modules\gallery_plus\components;

use humhub\helpers\Html;
use humhub\modules\space\models\Space;
use Yii;
use yii\web\Request;

/**
 * Request-scoped navigation state shared by the gallery view and management
 * screens. Keeps fullscreen mode and the "return to photos" origin consistent
 * across links, forms and controller redirects.
 */
class GalleryNavigationContext
{
    private const PARAM_FULLSCREEN = 'gpFullscreen';
    private const PARAM_RETURN = 'return';
    private const RETURN_PHOTOS = 'photos';

    private bool $fullscreen;
    private bool $returnToPhotos;

    public function __construct(bool $fullscreen = false, bool $returnToPhotos = false)
    {
        $this->fullscreen = $fullscreen;
        $this->returnToPhotos = $returnToPhotos;
    }

    public static function fromRequest(?Request $request = null): self
    {
        $request = $request ?? Yii::$app->request;

        return new self(
            (int)$request->get(self::PARAM_FULLSCREEN, 0) === 1,
            (string)$request->get(self::PARAM_RETURN, '') === self::RETURN_PHOTOS,
        );
    }

    public static function fromPost(?Request $request = null): self
    {
        $request = $request ?? Yii::$app->request;

        return new self(
            (int)$request->post(self::PARAM_FULLSCREEN, 0) === 1,
            (string)$request->post(self::PARAM_RETURN, '') === self::RETURN_PHOTOS,
        );
    }

    public function isFullscreen(): bool
    {
        return $this->fullscreen;
    }

    /**
     * @return array<string, int|string>
     */
    public function contextParams(): array
    {
        $params = [];

        if ($this->returnToPhotos) {
            $params[self::PARAM_RETURN] = self::RETURN_PHOTOS;
        }

        if ($this->fullscreen) {
            $params[self::PARAM_FULLSCREEN] = 1;
        }

        return $params;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function params(array $params = []): array
    {
        return array_merge($params, $this->contextParams());
    }

    /**
     * @param array<string, mixed> $params
     */
    public function url(Space $space, string $route, array $params = []): string
    {
        return $space->createUrl($route, $this->params($params));
    }

    public function backUrl(Space $space): string
    {
        return $space->createUrl(
            $this->returnToPhotos ? '/gallery_plus/gallery/all-images' : '/gallery_plus/gallery',
        );
    }

    public function backLabel(): string
    {
        return Yii::t(
            'GalleryPlusModule.base',
            $this->returnToPhotos ? 'Retour aux photos' : 'Retour aux galeries',
        );
    }

    public function hiddenInputs(): string
    {
        $html = '';

        if ($this->fullscreen) {
            $html .= Html::hiddenInput(self::PARAM_FULLSCREEN, '1');
        }

        if ($this->returnToPhotos) {
            $html .= Html::hiddenInput(self::PARAM_RETURN, self::RETURN_PHOTOS);
        }

        return $html;
    }

    /**
     * Preserve the current query (filters, sort, ...) while forcing fullscreen.
     *
     * @param array<string, mixed> $params
     */
    public function fullscreenUrl(Space $space, string $route, array $params = []): string
    {
        return $space->createUrl($route, array_merge(
            $this->currentQueryWithoutFullscreen(),
            $params,
            [self::PARAM_FULLSCREEN => 1],
        ));
    }

    /**
     * Preserve the current query (filters, sort, ...) while leaving fullscreen.
     *
     * @param array<string, mixed> $params
     */
    public function exitFullscreenUrl(Space $space, string $route, array $params = []): string
    {
        return $space->createUrl($route, array_merge(
            $this->currentQueryWithoutFullscreen(),
            $params,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function currentQueryWithoutFullscreen(): array
    {
        $query = Yii::$app->request->get();
        unset(
            $query[self::PARAM_FULLSCREEN],
            $query['gpResetFilters'],
            $query['_pjax'],
            $query['_'],
        );

        return $query;
    }
}
