<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Resources\Concerns;

use Reshapify\SendSeven\Data\Contact;
use Reshapify\SendSeven\Exceptions\SendSevenException;

/**
 * @internal mixed into Contacts
 */
trait ContactsHelpers
{
    /**
     * The contact whose phone number is this one, ignoring formatting.
     *
     * SendSeven's search is fuzzy and a workspace may be shared with other
     * apps, so only an exact match on the digits counts.
     *
     * @throws SendSevenException
     */
    public function findByPhone(string $phone): ?Contact
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        foreach ($this->list(pageSize: 100, search: $digits)->lazy() as $contact) {
            if ($this->contactMatchesPhone($contact, $digits)) {
                return $contact;
            }
        }

        return null;
    }

    /**
     * The contact with this phone number, created if there isn't one. Pass
     * the number in E.164 (+447700900123).
     *
     * @throws SendSevenException
     */
    public function findOrCreateByPhone(string $phone, ?string $name = null): Contact
    {
        return $this->findByPhone($phone) ?? $this->create(name: $name, phone: $phone);
    }

    /**
     * The contact whose email address matches (case-insensitively).
     *
     * @throws SendSevenException
     */
    public function findByEmail(string $email): ?Contact
    {
        $needle = strtolower(trim($email));

        if ($needle === '') {
            return null;
        }

        foreach ($this->list(pageSize: 100, search: $needle)->lazy() as $contact) {
            if ($contact->email !== null && strtolower(trim($contact->email)) === $needle) {
                return $contact;
            }

            foreach ($contact->contactMethods as $method) {
                if ($method->methodType === 'email' && strtolower(trim($method->value)) === $needle) {
                    return $contact;
                }
            }
        }

        return null;
    }

    private function contactMatchesPhone(Contact $contact, string $digits): bool
    {
        if ($contact->phone !== null && preg_replace('/\D/', '', $contact->phone) === $digits) {
            return true;
        }

        foreach ($contact->contactMethods as $method) {
            if (in_array($method->methodType, ['phone', 'whatsapp_id'], true) && preg_replace('/\D/', '', $method->value) === $digits) {
                return true;
            }
        }

        return false;
    }
}
