<?php

namespace Webkul\Admin\SystemHealth\Checks;

use Webkul\Core\Contracts\Channel;

abstract class ChannelSetupCheck extends AbstractCheck
{
    /**
     * Whether a channel still lacks what this check looks after.
     */
    abstract protected function missingIn(Channel $channel): bool;

    /**
     * Whether any channel still lacks it.
     */
    public function failing(): bool
    {
        return $this->incomplete() !== [];
    }

    /**
     * The channels to finish setting up, by name.
     */
    public function context(): array
    {
        return ['channels' => implode(', ', $this->incomplete())];
    }

    /**
     * The names of the channels that lack it.
     */
    protected function incomplete(): array
    {
        return core()->getAllChannels()
            ->filter(fn (Channel $channel) => $this->missingIn($channel))
            ->map(fn (Channel $channel) => $channel->name ?: $channel->code)
            ->values()
            ->all();
    }

    /**
     * The codes among the given ones whose method is switched on in a channel.
     */
    protected function active(string $section, array $codes, Channel $channel): array
    {
        return array_values(array_filter(
            $codes,
            fn (string $code) => (bool) core()->getConfigData("sales.{$section}.{$code}.active", $channel->code),
        ));
    }
}
