<?php

namespace App\View\Components;

use App\Services\MarketplaceAdService;
use Illuminate\View\Component;
use Illuminate\View\View;

class MarketplaceAd extends Component
{
    public ?array $ad;
    public array $rotationOptions;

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
    }

    public function render(): View
    {
        return view('components.marketplace-ad');
    }
}
