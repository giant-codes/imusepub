<?php

namespace App\View\Components;

use App\Services\MarketplaceAdService;
use Illuminate\View\Component;
use Illuminate\View\View;

class MarketplaceAd extends Component
{
    public ?array $ad;

    public array $rotationOptions;

    /** @var array<string, string> variant => registry ref for its rotation payload */
    public array $rotationRefs = [];

    public function __construct(string $placement, public string $device = 'both', public int $rotation = 0)
    {
        $service = app(MarketplaceAdService::class);
        $this->ad = $service->forPlacement($placement, $rotation);
        $this->rotationOptions = $service->rotationOptions($placement, $rotation);
        if ($device !== 'both' && $this->ad) {
            $this->ad['mobile'] = $device === 'mobile' ? $this->ad['mobile'] : null;
            $this->ad['desktop'] = $device === 'desktop' ? $this->ad['desktop'] : null;
            $this->ad['mode'] = $this->ad['mobile'] ? 'mobile-only' : ($this->ad['desktop'] ? 'desktop-only' : 'none');
            if ($this->ad['mode'] === 'none') {
                $this->ad = null;
            }
        }

        // The rotation goes into the page registry, not onto the anchor: every slot shares the
        // same pool, so an anchor only needs a pool ref plus its own rotation offset.
        if ($this->ad) {
            $pools = $service->rotationPool($placement);
            foreach (['mobile', 'desktop'] as $variant) {
                if ($this->ad[$variant]) {
                    $pool = $pools[$variant] ?? [];
                    $this->rotationRefs[$variant] = $service->registerPool($pool).':'.$this->rotationOffset($pool, $this->rotationOptions[$variant] ?? []);
                }
            }
        }
    }

    /** Where this slot's payload begins inside the shared, unrotated pool. */
    private function rotationOffset(array $pool, array $payload): int
    {
        $first = $payload[0]['campaign'] ?? null;

        if ($first === null) {
            return 0;
        }

        foreach ($pool as $index => $option) {
            if (($option['campaign'] ?? null) === $first) {
                return $index;
            }
        }

        return 0;
    }

    public function render(): View
    {
        return view('components.marketplace-ad');
    }
}
