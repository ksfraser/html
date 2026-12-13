<?php

declare(strict_types=1);

namespace Ksfraser\HTML\Crud;

use Ksfraser\HTML\Form\FormBuilder;

/**
 * FieldForm — metadata-driven add/edit form renderer.
 *
 * Consumes the FR-006-007 field-metadata schema and delegates element
 * construction to FormBuilder:
 *
 * ```php
 * $metadata = [
 *     'label' => 'Grade',
 *     'pk'    => 'grade_id',
 *     'fields'=> [
 *         'grade_code' => ['label' => 'Code', 'type' => 'text', 'required' => true,
 *                          'max' => 20, 'showInForm' => true, 'colClass' => 'col-md-2'],
 *         'min_salary' => ['label' => 'Min Salary', 'type' => 'number',
 *                          'step' => '0.01', 'min' => 0, 'showInForm' => true,
 *                          'colClass' => 'col-md-2'],
 *         'is_active'  => ['label' => 'Active', 'type' => 'checkbox', 'showInForm' => true],
 *     ],
 * ];
 * echo (new FieldForm($metadata, ['grade_code' => 'P1']))->render();
 * ```
 *
 * FK selects are driven by the $fkOptions map: key = form field name,
 * value = ['value' => 'label'] option list (optionally including a blank).
 *
 * Framework-agnostic: returns plain HTML strings using Bootstrap grid
 * classes (colClass, `form-label`, `form-control`, `form-check-input`).
 *
 * @see BR-006 (Cross-Module DDL Caching)
 * @see FR-006-006 (Blank Option & Mandatory Validation)
 * @see FR-006-007 (Field Metadata Structure)
 *
 * @package Ksfraser\HTML\Crud
 * @since 1.0.0
 */
class FieldForm
{
    /** @var array Field metadata */
    private array $metadata;

    /** @var array Existing values for the add/edit form */
    private array $values;

    /** @var array FK option lists keyed by field name */
    private array $fkOptions;

    /** @var array Form render options */
    private array $options;

    /**
     * @param array $metadata  FR-006-007 field metadata
     * @param array $values    Field name => current value (empty for add)
     * @param array $fkOptions Field name => ['value' => 'label'] options for selects
     * @param array $options   {
     *     @var string $id       Form id attribute
     *     @var array  $hidden   Keys/values rendered as hidden inputs (e.g. pk)
     * }
     */
    public function __construct(array $metadata, array $values = [], array $fkOptions = [], array $options = [])
    {
        $this->metadata = $metadata;
        $this->values = $values;
        $this->fkOptions = $fkOptions;
        $this->options = $options;
    }

    /**
     * Render the form fields grid.
     *
     * @return string Bootstrap grid of labelled form controls
     * @since 1.0.0
     */
    public function render(): string
    {
        $builder = new FormBuilder();
        $builder = $builder->withData($this->values);

        $html = '<div class="row">';

        foreach ($this->getFormFields() as $name => $field) {
            $html .= $this->renderField($builder, $name, $field);
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * HTML string accessor (convention-compatible).
     *
     * @return string
     * @since 1.0.0
     */
    public function getHtml(): string
    {
        return $this->render();
    }

    /**
     * Static convenience renderer.
     *
     * @param array $metadata  FR-006-007 field metadata
     * @param array $values    Current values
     * @param array $fkOptions FK select options
     * @param array $options   Render options
     * @return string
     * @since 1.0.0
     */
    public static function renderForm(array $metadata, array $values = [], array $fkOptions = [], array $options = []): string
    {
        return (new self($metadata, $values, $fkOptions, $options))->render();
    }

    /**
     * Fields to render in the form (showInForm === true).
     *
     * @return array<string,array>
     * @since 1.0.0
     */
    public function getFormFields(): array
    {
        $fields = [];
        foreach (($this->metadata['fields'] ?? []) as $name => $field) {
            if (!empty($field['showInForm'])) {
                $fields[$name] = $field;
            }
        }
        return $fields;
    }

    /**
     * Render one labelled form control.
     *
     * @param FormBuilder $builder
     * @param string      $name
     * @param array       $field
     * @return string
     * @since 1.0.0
     */
    public function renderField(FormBuilder $builder, string $name, array $field): string
    {
        $label = $field['label'] ?? $name;
        $colClass = $field['colClass'] ?? 'col-md-4';
        $required = !empty($field['required']);

        $html = '<div class="' . htmlspecialchars($colClass, ENT_QUOTES, 'UTF-8') . ' mb-3">';

        $html .= '<label class="form-label" for="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '">';
        if ($required) {
            $html .= '<span class="text-danger">*</span> ';
        }
        $html .= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8');
        $html .= '</label>';

        $html .= $this->renderControl($builder, $name, $field);

        $html .= '</div>';
        return $html;
    }

    /**
     * Build and render a single control, delegating to FormBuilder.
     *
     * @param FormBuilder $builder
     * @param string      $name
     * @param array       $field
     * @return string
     * @since 1.0.0
     */
    public function renderControl(FormBuilder $builder, string $name, array $field): string
    {
        $type = $field['type'] ?? 'text';
        $required = !empty($field['required']);
        $value = $this->currentValue($name, $field);

        switch ($type) {
            case 'select':
                return $this->renderSelect($builder, $name, $field, $value);
            case 'radio':
                return $this->renderRadio($builder, $name, $field, $value);
            case 'checkbox':
                return $this->renderCheckbox($builder, $name, $field, $value);
            case 'textarea':
                $element = $builder->textarea($name, (string)($value === null ? '' : $value));
                $this->applyControlAttributes($element, $field, $required);
                return $element->getHtml();
            case 'number':
                $element = $builder->number($name, $value === null ? null : (string)$value);
                $this->applyControlAttributes($element, $field, $required);
                if (isset($field['step'])) {
                    $element->setAttribute('step', (string)$field['step']);
                }
                if (isset($field['min'])) {
                    $element->setAttribute('min', (string)$field['min']);
                }
                return $element->getHtml();
            case 'date':
                $element = $builder->date($name, $value === null ? null : (string)$value);
                $this->applyControlAttributes($element, $field, $required);
                return $element->getHtml();
            case 'text':
            default:
                $element = $builder->text($name, $value === null ? null : (string)$value);
                $this->applyControlAttributes($element, $field, $required);
                if (isset($field['max'])) {
                    $element->setAttribute('maxlength', (string)$field['max']);
                }
                return $element->getHtml();
        }
    }

    /**
     * @param FormBuilder $builder
     * @param string      $name
     * @param array       $field
     * @param mixed       $value
     * @return string
     */
    private function renderSelect(FormBuilder $builder, string $name, array $field, $value): string
    {
        $options = $this->fkOptions[$name] ?? [];
        $options = $this->prepareSelectOptions($options, $field);

        $default = ($value === null || $value === '') ? '' : (string)$value;
        $element = $builder->select($name, $options, $default);
        $element->setAttribute('class', 'form-select');

        $required = !empty($field['required']);
        if ($required) {
            $element->setAttribute('required', 'required');
            $element->setAttribute('data-required', '1');
        }

        return $element->getHtml();
    }

    /**
     * @param array $options
     * @param array $field
     * @return array
     */
    private function prepareSelectOptions(array $options, array $field): array
    {
        $mindatory = !empty($field['required']);
        if (!$mindatory && !empty($field['blankLabel'])) {
            $options = ['' => $field['blankLabel']] + $options;
        }
        return $options;
    }

    /**
     * Render a radio button group. fk_options provides ['value' => 'label'] pairs.
     *
     * @param FormBuilder $builder
     * @param string      $name
     * @param array       $field
     * @param mixed       $value
     * @return string
     */
    private function renderRadio(FormBuilder $builder, string $name, array $field, $value): string
    {
        $options = $this->fkOptions[$name] ?? [];
        $required = !empty($field['required']);
        $checkedValue = ($value === null || $value === '') ? '' : (string)$value;

        $html = '<div class="form-radio-group">';
        foreach ($options as $optValue => $optLabel) {
            $isChecked = (string)$optValue === $checkedValue;
            $element = $builder->radio($name, $optValue, $isChecked);
            $element->setAttribute('class', 'form-check-input');
            $html .= '<div class="form-check form-check-inline">';
            $html .= $element->getHtml();
            $html .= '<label class="form-check-label" for="' . htmlspecialchars($name . '_' . $optValue, ENT_QUOTES, 'UTF-8') . '">';
            $html .= htmlspecialchars((string)$optLabel, ENT_QUOTES, 'UTF-8');
            $html .= '</label>';
            $html .= '</div>';
        }
        $html .= '</div>';

        if ($required) {
            $html .= '<input type="hidden" name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" value="" required data-required="1">';
        }

        return $html;
    }

    /**
     * @param FormBuilder $builder
     * @param string      $name
     * @param array       $field
     * @param mixed       $value
     * @return string
     */
    private function renderCheckbox(FormBuilder $builder, string $name, array $field, $value): string
    {
        $on = (bool)$value;
        $element = $builder->checkbox($name, '1', $on);
        $element->setAttribute('class', 'form-check-input');
        return '<div class="form-check form-switch">' . $element->getHtml()
            . '</div>';
    }

    /**
     * @param object $element
     * @param array  $field
     * @param bool   $required
     */
    private function applyControlAttributes($element, array $field, bool $required): void
    {
        if ($element instanceof \Ksfraser\HTML\Elements\HtmlInput
            || $element instanceof \Ksfraser\HTML\Elements\HtmlTextarea
        ) {
            $element->setAttribute('class', 'form-control');
            if ($required) {
                $element->setAttribute('required', 'required');
                $element->setAttribute('data-required', '1');
            }
        }
    }

    /**
     * @param string $name
     * @param array  $field
     * @return mixed
     */
    private function currentValue(string $name, array $field)
    {
        if (array_key_exists($name, $this->values)) {
            return $this->values[$name];
        }
        return $field['default'] ?? null;
    }
}
