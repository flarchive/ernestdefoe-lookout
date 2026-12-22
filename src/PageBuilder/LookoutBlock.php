<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\PageBuilder;

use ErnestDefoe\PageBuilder\Block\BlockInterface;
use Flarum\User\User;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Lookout" as a Page Builder block (registered from extend.php only when Page Builder is enabled):
 * what Lookout is for guests, the way to the dashboard for members. The browser draws it from the
 * session and Lookout's forum attributes alone (js/src/forum/homeBlock.tsx), so resolve() hands
 * Page Builder nothing and the block costs no query.
 */
class LookoutBlock implements BlockInterface
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function type(): string
    {
        return 'lookout';
    }

    public function name(): string
    {
        return $this->translator->trans('ernestdefoe-lookout.lib.block_name');
    }

    public function icon(): string
    {
        return 'fas fa-binoculars';
    }

    public function category(): string
    {
        return 'forum';
    }

    public function defaultSettings(): array
    {
        return [];
    }

    public function settingsSchema(): array
    {
        return [];
    }

    public function resolve(array $settings, User $actor): array
    {
        return [];
    }
}
