<?php

namespace App\View\Components;

use App\Services\MarketplaceAdService;
use Illuminate\View\Component;
use Illuminate\View\View;

class MarketplaceAd extends Component
{
    public ?array $ad;

    public function __construct(string $placement, public string $device = 'both', public int $rotation = 0)
    {
        $this->ad = app(MarketplaceAdService::class)->forPlacement($placement, $rotation);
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
