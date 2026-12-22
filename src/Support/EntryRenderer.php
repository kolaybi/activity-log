<?php

namespace KolayBi\ActivityLog\Support;

use BackedEnum;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Arr;
use KolayBi\ActivityLog\AbstractActivity;
use KolayBi\ActivityLog\Contracts\ActivityActor;
use KolayBi\ActivityLog\Contracts\ActivityParameterResolver;
use KolayBi\ActivityLog\Enums\EntryVariant;
use KolayBi\ActivityLog\Exceptions\MissingEntryTranslationException;
use KolayBi\ActivityLog\Models\Activity;

final class EntryRenderer
{
    public function __construct(
        private readonly ActivityParameterResolver $resolver,
        private readonly Translator $translator,
    ) {}

    public function render(Activity $activity): ?string
    {
        $variant = $activity->entryVariant();

        if (null === $variant) {
            return null;
        }

        $key = $this->translationKey($activity->type, $variant);

        if (null === $key) {
            report(MissingEntryTranslationException::for($activity->type, $variant, $this->translator->getLocale()));

            return null;
        }

        return $this->translator->get($key, $this->replacements($activity));
    }

    private function translationKey(string $type, EntryVariant $variant): ?string
    {
        $base = "activities.{$type}";
        $candidates = EntryVariant::FULL === $variant ? ["{$base}.full", $base] : ["{$base}.{$variant->value}"];

        return array_find($candidates, function (string $key) {
            $line = $this->translator->get($key);

            return is_string($line) && $line !== $key;
        });
    }

    private function replacements(Activity $activity): array
    {
        $visibility = $activity->visibility();
        $subjectVisible = $visibility->allows($activity->subject_type);
        $targetVisible = $visibility->allows($activity->target_type);
        $parameters = $activity->parameters;

        $activityValues = array_merge(
            $parameters['details'] ?? [],
            $subjectVisible ? $parameters['subject'] ?? [] : [],
            $targetVisible ? $parameters['target'] ?? [] : [],
        );

        $packageValues = array_filter([
            'creator'    => $this->escape($this->creatorName($activity)),
            'subject_id' => $subjectVisible ? $activity->subject_id : null,
            'target_id'  => $targetVisible ? $activity->target_id : null,
        ], fn(?string $value) => null !== $value);

        return array_merge(
            Arr::except(($this->resolver)($activity), AbstractActivity::RESERVED_PARAMETERS),
            array_map($this->escape(...), $this->resolveEnums($activityValues)),
            $packageValues,
        );
    }

    private function creatorName(Activity $activity): string
    {
        if (null === $activity->creator_type) {
            return $this->translator->get('activity-log::actors.system');
        }

        $creator = $activity->creator;

        return $creator instanceof ActivityActor
            ? $creator->activityActorName()
            : $this->translator->get('activity-log::actors.deleted');
    }

    private function resolveEnums(array $values): array
    {
        return array_map(function (mixed $value) {
            if (!is_array($value) || !isset($value['enum'], $value['value'], $value['function'])) {
                return $value;
            }

            $enumClass = $value['enum'];

            if (!is_string($enumClass) || !enum_exists($enumClass) || !is_a($enumClass, BackedEnum::class, true)) {
                return $value;
            }

            return $enumClass::tryFrom($value['value'])?->{$value['function']}();
        }, $values);
    }

    private function escape(mixed $value): mixed
    {
        if (!is_string($value) || 'markdown' !== config('kolaybi.activity-log.entry_format', 'markdown')) {
            return $value;
        }

        return Markdown::escape($value);
    }
}
