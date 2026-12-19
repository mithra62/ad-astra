<?php

namespace AdAstra\Field;

use AdAstra\Blueprint\Blueprint;
use AdAstra\Blueprint\Contracts\ProvidesBlueprint;
use AdAstra\Models\Field;
use InvalidArgumentException;

abstract class AbstractField implements ProvidesBlueprint
{
    /**
     * @var string
     */
    protected string $handle = '';

    /**
     * @var string
     */
    protected string $name = '';

    /**
     * @var array
     */
    protected array $settings = [];

    /**
     * @var array
     */
    protected array $settings_form = [];

    /**
     * @var Field|null
     */
    protected ?Field $field;

    /**
     * @var array
     */
    protected array $rules = [];

    /**
     * Memoised blueprint built from $settings_form. Safe to cache: the schema
     * is a fixed class property, not per-request state.
     */
    private ?Blueprint $blueprintCache = null;

    public function __construct(array $settings, ?Field $field = null)
    {
        $this->settings = $settings;
        $this->field = $field;
    }

    /**
     * @param Field $field
     * @return $this
     */
    public function setField(Field $field): AbstractField
    {
        $this->field = $field;
        return $this;
    }

    /**
     * The field_values column this type reads and writes.
     * Must return one of: value_text, value_integer, value_float,
     *                     value_date, value_boolean, value_json
     *
     * Not called for relational field types — see isRelational().
     */
    abstract public function storageColumn(): string;

    /**
     * Relational field types store data in entry_relationships rather than
     * field_values. EntryRepository routes them to a pivot sync instead of
     * a FieldValue upsert.
     */
    public function isRelational(): bool
    {
        return false;
    }

    /**
     * Validate the given raw value for this field type.
     * Return true on success, or a string error message on failure.
     */
    public function validate(mixed $value): bool|string
    {
        return true;
    }

    /**
     * @return array
     */
    public function getRules(): array
    {
        return $this->rules;
    }

    /**
     * Cast the raw stored value to the appropriate PHP type before returning it.
     */
    public function cast(mixed $value): mixed
    {
        return $value;
    }

    /**
     * Convert a wire-format value for use in a WHERE clause against the storage
     * column. Default delegates to prepareForStorage() with a fallback so bad
     * code-level query input produces zero results rather than a 500.
     */
    public function prepareForQuery(mixed $value): mixed
    {
        try {
            return $this->prepareForStorage($value);
        } catch (InvalidArgumentException) {
            return $value;
        }
    }

    /**
     * Convert a validated wire-format value into the form written to the storage
     * column. Assumes the FormRequest pipeline (or another caller) has already
     * validated input via this field type's getRules().
     *
     * Implementations MAY throw InvalidArgumentException for structurally-impossible
     * input — but this should be unreachable via the normal HTTP write path.
     */
    public function prepareForStorage(mixed $value): mixed
    {
        return $value;
    }

    public function getSetting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    /**
     * The blueprint (typed fieldset) describing this type's settings form.
     * Backs settingsDefaults()/settingsRules() and the render/filter paths.
     */
    public function blueprint(): Blueprint
    {
        return $this->blueprintCache ??= Blueprint::fromArray($this->settings_form);
    }

    public function settingsForm(): array
    {
        return $this->settings_form;
    }

    public function settingsDefaults(): array
    {
        return $this->blueprint()->defaults();
    }

    public function settingsRules(): array
    {
        return $this->blueprint()->rules('settings');
    }

    public function settingsFormOptions(): array
    {
        return [];
    }

    /**
     * @param array $params
     * @return string
     */
    public function render(array $params): string
    {
        return '';
    }

    /**
     * @return string
     */
    public function handle(): string
    {
        return $this->handle;
    }

    /**
     * @return string
     */
    public function name(): string
    {
        return $this->name;
    }

    public function value($value)
    {
        return $value;
    }
}
