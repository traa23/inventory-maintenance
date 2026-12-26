<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Change passwords. A changed password signs the account out everywhere it was signed in with the old one.
 */
class AccountPassword
{
    private const int TEMPORARY_LENGTH = 10;

    /** Letters and digits that cannot be mistaken for one another when read aloud. */
    private const string TEMPORARY_CHARACTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * Replace the password of the signed-in user, who stays signed in on this device only.
     */
    public function change(User $user, string $password): void
    {
        $this->save($user, $password, false);
        Auth::logoutOtherDevices($password);
        $this->inventory->audit($user->id, 'profile.password_changed', $user);
    }

    /**
     * Give the user a temporary password that has to be replaced at the next sign-in.
     */
    public function issueTemporary(User $user, int $issuedBy): string
    {
        $last = strlen(self::TEMPORARY_CHARACTERS) - 1;
        $password = implode('', array_map(fn () => self::TEMPORARY_CHARACTERS[random_int(0, $last)], range(1, self::TEMPORARY_LENGTH)));

        $this->save($user, $password, true);
        $this->inventory->audit($issuedBy, 'user.password_reset', $user);

        return $password;
    }

    private function save(User $user, string $password, bool $mustChange): void
    {
        $user->forceFill([
            'password' => $password,
            'must_change_password' => $mustChange,
            'password_reset_requested_at' => null,
        ])->save();
    }
}
