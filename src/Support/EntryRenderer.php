<?php

namespace KolayBi\ActivityLog\Support;

use BackedEnum;
use Illuminate\Support\Arr;
use Illuminate\Translation\Translator;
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

        $sentence = $this->findSentence($activity->type, $variant);

        if (null === $sentence) {
            report(MissingEntryTranslationException::for($activity->type, $variant, $this->translator->getLocale()));

            return null;
        }

        [$key, $locale] = $sentence;

        return $this->translator->get($key, $this->replacements($activity), $locale, false);
    }

    private function findSentence(string $type, EntryVariant $variant): ?array
    {
        $base = "activities.{$type}";
        $keys = EntryVariant::FULL === $variant ? ["{$base}.full", $base] : ["{$base}.{$variant->value}"];
        $locales = array_unique([$this->translator->getLocale(), $this->translator->getFallback()]);

        foreach ($locales as $locale) {
            foreach ($keys as $key) {
                if ($this->translator->has($key, $locale, false) && is_string($this->translator->get($key, [], $locale, false))) {
                    return [$key, $locale];
                }
            }
        }

        return null;
    }

    private function replacements(Activity $activity): array
    {
        $visibility = $activity->visibility();
        $subjectVisible = $visibility->allows($activity->subject_type);
        $targetVisible = $visibility->allows($activity->target_type);
        $parameters = $activity->parameters;

        $activityValues = Arr::except(array_merge(
            $parameters['details'] ?? [],
            $subjectVisible ? $parameters['subject'] ?? [] : [],
            $targetVisible ? $parameters['target'] ?? [] : [],
        ), AbstractActivity::RESERVED_PARAMETERS);

        $packageValues = array_filter([
            'creator'    => $this->escape($this->creatorName($activity)),
            'subject_id' => $subjectVisible ? $activity->subject_id : null,
            'target_id'  => $targetVisible ? $activity->target_id : null,
        ], fn(?string $value) => null !== $value);

        return array_merge(
            Arr::except(($this->resolver)($activity), AbstractActivity::RESERVED_PARAMETERS),
            array_map($this->escape(...), array_filter($this->resolveEnums($activityValues), fn(mixed $value) => !is_array($value))),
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
        if (!is_string($value) || 'plain' === config('kolaybi.activity-log.entry_format', 'markdown')) {
            return $value;
        }

        return Markdown::escape($value);
    }
}
