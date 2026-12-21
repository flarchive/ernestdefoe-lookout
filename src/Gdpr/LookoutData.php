<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Gdpr;

use ErnestDefoe\Lookout\Support\MemberData;
use Flarum\Gdpr\Data\Type;
use Illuminate\Container\Container;

/**
 * flarum/gdpr data type: a member's Lookout data in their export, and erased with their account.
 * Registered only while flarum/gdpr is enabled (extend.php, Extend\Conditional).
 *
 * flarum/gdpr builds each type with `new` and fixed arguments, so MemberData can't be injected:
 * memberData() resolves it from the container, the same way gdpr's own Type::staticTranslator() does.
 */
class LookoutData extends Type
{
    public static function dataType(): string
    {
        return 'Lookout';
    }

    public static function exportDescription(): string
    {
        return self::staticTranslator()->trans('ernestdefoe-lookout.lib.gdpr.export_description');
    }

    public static function anonymizeDescription(): string
    {
        return self::deleteDescription();
    }

    public static function deleteDescription(): string
    {
        return self::staticTranslator()->trans('ernestdefoe-lookout.lib.gdpr.delete_description');
    }

    public static function piiFields(): array
    {
        return ['url', 'tcp_host', 'domain', 'address'];
    }

    public function export(): ?array
    {
        $data = self::memberData()->export((int) $this->user->id);
        $files = [];
        foreach ($data as $name => $rows) {
            if ($rows !== []) {
                $files[] = ["lookout/$name.json" => $this->encodeForExport($rows)];
            }
        }

        return $files === [] ? null : $files;
    }

    /** A monitor isn't content other members rely on: anonymizing a member removes it like deleting does. */
    public function anonymize(): void
    {
        $this->delete();
    }

    public function delete(): void
    {
        self::memberData()->erase((int) $this->user->id);
    }

    private static function memberData(): MemberData
    {
        return Container::getInstance()->make(MemberData::class);
    }
}
