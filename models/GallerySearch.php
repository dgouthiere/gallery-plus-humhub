<?php

namespace humhub\modules\gallery_plus\models;

use humhub\modules\content\models\Content;
use humhub\modules\gallery_plus\permissions\ManageAllGalleries;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use DateTimeImmutable;
use yii\base\Model;

class GallerySearch extends Model
{
    public $keyword;
    public $dateFrom;
    public $dateTo;

    /** @var array<int, int|string> Selected visibility statuses */
    public $statuses = [];

    public function rules()
    {
        return [
            [['keyword'], 'string', 'max' => 255],
            [['dateFrom', 'dateTo'], 'safe'],
            [['statuses'], 'safe'],
        ];
    }

    public function hasFilters(): bool
    {
        return $this->keyword !== null && $this->keyword !== ''
            || $this->dateFrom !== null && $this->dateFrom !== ''
            || $this->dateTo !== null && $this->dateTo !== ''
            || !empty($this->normalizedStatuses());
    }

    public function buildQuery(Space $space, ?User $user = null)
    {
        $query = Gallery::find()->contentContainer($space);
        $isModerator = $user !== null && (
            $space->isAdmin($user)
            || $space->getPermissionManager($user)->can(new ManageAllGalleries())
        );

        if ($isModerator) {
            $query->andWhere(['!=', 'content.state', Content::STATE_DELETED]);
        } else {
            $query->readable();

            if ($user !== null) {
                $query->andWhere([
                    'or',
                    ['gallery_plus_gallery.created_by' => $user->id],
                    ['gallery_plus_gallery.visibility' => [
                        Gallery::VISIBILITY_MEMBERS,
                        Gallery::VISIBILITY_PUBLIC,
                    ]],
                ]);
            } else {
                $query->andWhere(['gallery_plus_gallery.visibility' => Gallery::VISIBILITY_PUBLIC]);
            }
        }

        $statuses = $this->normalizedStatuses();
        if (!empty($statuses)) {
            $query->andWhere(['gallery_plus_gallery.visibility' => $statuses]);
        }

        if ($this->keyword !== null && trim($this->keyword) !== '') {
            $keyword = trim($this->keyword);
            $query->andWhere([
                'or',
                ['like', 'gallery_plus_gallery.title', $keyword],
                ['like', 'gallery_plus_gallery.description', $keyword],
            ]);
        }

        $from = $this->parseDate($this->dateFrom, false);
        if ($from !== null) {
            $query->andWhere(['>=', 'gallery_plus_gallery.updated_at', $from->format('Y-m-d H:i:s')]);
        }

        $to = $this->parseDate($this->dateTo, true);
        if ($to !== null) {
            $query->andWhere(['<=', 'gallery_plus_gallery.updated_at', $to->format('Y-m-d H:i:s')]);
        }

        if ($user !== null && $space->isSpaceOwner($user->id)) {
            $query->orderBy([
                'gallery_plus_gallery.sort_order' => SORT_ASC,
                'gallery_plus_gallery.created_at' => SORT_DESC,
                'gallery_plus_gallery.id' => SORT_DESC,
            ]);
        } else {
            $query->orderBy([
                'gallery_plus_gallery.created_at' => SORT_DESC,
                'gallery_plus_gallery.id' => SORT_DESC,
            ]);
        }

        return $query;
    }

    /**
     * @return int[]
     */
    private function normalizedStatuses(): array
    {
        $allowed = array_map('intval', array_keys(Gallery::getVisibilityOptions()));
        $statuses = array_map('intval', (array)$this->statuses);

        return array_values(array_intersect($statuses, $allowed));
    }

    private function parseDate(?string $value, bool $endOfDay): ?DateTimeImmutable
    {
        if (empty($value)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false) {
            return null;
        }

        return $endOfDay ? $date->setTime(23, 59, 59) : $date->setTime(0, 0, 0);
    }
}
