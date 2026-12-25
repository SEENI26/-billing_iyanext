<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Support\IndianMobile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What may be typed for a person, in every place that adds or changes one. */
class PersonDetails
{
    public const FIELDS = ['name', 'login_id', 'email', 'mobile', 'language'];

    public const UNIQUE = ['login_id', 'email', 'mobile'];

    /** Starts with a letter and never has an @, so it cannot be read as a mobile number or an email. */
    private const LOGIN_ID = '/^[a-z][a-z0-9._-]{3,31}$/';

    public static function normalise(array $input): array
    {
        foreach (array_intersect(self::UNIQUE, array_keys($input)) as $key) {
            if (is_string($input[$key])) {
                $text = mb_strtolower(trim($input[$key]));
                $input[$key] = ($key === 'mobile' ? IndianMobile::normalise($text) ?? $text : $text) ?: null;
            }
        }

        return $input;
    }

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'login_id' => ['nullable', 'string', 'regex:'.self::LOGIN_ID],
            'email' => ['nullable', 'email', 'max:255'],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'language' => [Rule::in(['en', 'ta'])],
        ];
    }

    public static function messages(): array
    {
        return [
            'mobile.regex' => __('Enter a 10-digit Indian mobile number.'),
            'login_id.regex' => __('Use 4 to 32 small letters, numbers, dots, dashes or underscores, starting with a letter.'),
        ];
    }

    /** Checks the input against these rules, and that nobody else signs in with it. */
    public static function validate(array $input, array $rules, ?int $exceptId = null): array
    {
        $data = Validator::make(self::normalise($input), $rules, self::messages())->validate();
        $identity = app(IdentityLookup::class);
        $taken = array_filter(self::UNIQUE, fn ($key) => isset($data[$key]) && $identity->taken($key, $data[$key], $exceptId));
        if ($taken) {
            throw ValidationException::withMessages(array_fill_keys($taken, __('Someone already signs in with this.')));
        }

        return $data;
    }

    /** Someone who is invited may have an account already, which is found by their email. */
    public static function validateInvited(array $input, array $rules = []): array
    {
        $own = self::rules();
        $email = self::normalise($input)['email'] ?? null;

        return self::validate($input, ['email' => ['required', ...$own['email']]] + $rules + $own, is_string($email) ? app(IdentityLookup::class)->byEmail($email)?->id : null);
    }

    /** Which of these a unique key in the database refused. */
    public static function refused(string $message): string
    {
        return array_find(self::UNIQUE, fn ($key) => str_contains($message, "users_{$key}_unique")) ?? 'email';
    }
}
