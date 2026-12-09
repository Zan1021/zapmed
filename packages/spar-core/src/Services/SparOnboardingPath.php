<?php

namespace Zapmed\SparCore\Services;

use Zapmed\SparCore\Models\SparPatient;

/**
 * Decides which onboarding path a member is on.
 *
 *   complete       every required field is present
 *   needs_details  at least one required field is blank
 *
 * Required and optional fields come from config('spar.onboarding.*'). Optional
 * fields never change the path; they only add fields to the details form.
 */
class SparOnboardingPath
{
    public const COMPLETE = 'complete';
    public const NEEDS_DETAILS = 'needs_details';

    /** Fields the details form is allowed to write. The number and profile code are never editable here. */
    public const EDITABLE = ['first_name', 'last_name', 'email'];

    /** @return array<int, string> */
    public function required(): array
    {
        return (array) config('spar.onboarding.required', ['first_name', 'last_name', 'cellphone']);
    }

    /** @return array<int, string> */
    public function optional(): array
    {
        return (array) config('spar.onboarding.optional', ['email']);
    }

    /**
     * Required fields that are blank for this member.
     *
     * @return array<int, string>
     */
    public function missing(SparPatient $patient): array
    {
        return array_values(array_filter(
            $this->required(),
            fn (string $field) => $this->isBlank($patient, $field)
        ));
    }

    public function for(SparPatient $patient): string
    {
        return $this->missing($patient) === [] ? self::COMPLETE : self::NEEDS_DETAILS;
    }

    /**
     * Fields the details form should show: missing required ones the member can
     * fill in, plus optional ones that are blank. Order: required first.
     *
     * @return array<int, string>
     */
    public function formFields(SparPatient $patient): array
    {
        $fields = array_values(array_intersect($this->missing($patient), self::EDITABLE));

        foreach ($this->optional() as $field) {
            if (in_array($field, self::EDITABLE, true) && $this->isBlank($patient, $field)) {
                $fields[] = $field;
            }
        }

        return array_values(array_unique($fields));
    }

    /**
     * True when the details step still has something REQUIRED to ask. A member
     * who only lacks a cell number (not editable on the form) or only an optional
     * email is not sent to the form.
     */
    public function needsDetailsStep(SparPatient $patient): bool
    {
        return $patient->details_completed_at === null
            && array_intersect($this->missing($patient), self::EDITABLE) !== [];
    }

    private function isBlank(SparPatient $patient, string $field): bool
    {
        $value = $field === 'cellphone' ? $patient->primaryPhone() : $patient->{$field};

        return trim((string) $value) === '';
    }
}
