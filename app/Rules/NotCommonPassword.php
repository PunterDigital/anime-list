<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses the passwords people try first (card 6689). The list is in the code, so no password,
 * or part of one, goes to an outside service. Only whole matches count: "sunflower-in-march"
 * is fine, "sunflower1" isn't.
 */
class NotCommonPassword implements ValidationRule
{
    /** Words that make a common password alone, doubled, or with one of ENDINGS. */
    private const WORDS = [
        'password', 'passwort', 'passw0rd', 'p@ssword', 'p@ssw0rd', 'pa$$word', 'pa$$w0rd', 'motdepasse', 'contrasena',
        'welcome', 'qwerty', 'qwertz', 'azerty', 'qwertyuiop', 'asdfgh', 'asdfghjkl', 'zxcvbn', 'zxcvbnm', 'abc', 'abcd',
        'abcdef', 'abcdefg', 'abcdefgh', 'letmein', 'changeme', 'default', 'secret', 'master', 'admin', 'administrator',
        'login', 'user', 'test', 'testing', 'guest', 'root', 'iloveyou', 'loveyou', 'lovely', 'loveme', 'princess',
        'sunshine', 'sunflower', 'monkey', 'dragon', 'shadow', 'football', 'baseball', 'basketball', 'superman', 'batman',
        'spiderman', 'pokemon', 'pikachu', 'starwars', 'computer', 'internet', 'samsung', 'google', 'michael', 'jordan',
        'jennifer', 'jessica', 'ashley', 'charlie', 'daniel', 'thomas', 'hunter', 'killer', 'ranger', 'soccer', 'hockey',
        'summer', 'winter', 'spring', 'autumn', 'chocolate', 'cookie', 'butterfly', 'flower', 'freedom', 'whatever',
        'trustno', 'babygirl', 'liverpool', 'chelsea', 'arsenal', 'barcelona', 'mustang', 'corvette', 'ferrari',
        'mercedes', 'anime', 'anitrack', 'naruto', 'sasuke', 'itachi', 'kakashi', 'onepiece', 'dragonball', 'goku',
        'bleach', 'sakura', 'hatsunemiku',
    ];

    private const ENDINGS = [
        '', '0', '1', '2', '3', '7', '9', '00', '01', '10', '11', '12', '13', '21', '22', '69', '77', '88', '99', '007', '101',
        '111', '123', '321', '666', '777', '1234', '4321', '12345', '123456', '1234567', '12345678', '123456789',
        '!', '!!', '1!', '12!', '123!', '1234!', '@1', '@12', '@123', '@1234', '#1', '#123',
    ];

    private const OTHERS = [
        '1q2w3e4r', '1q2w3e4r5t', '1qaz2wsx', '1qaz2wsx3edc', '1qazxsw2', 'zaq12wsx', 'zaq1zaq1', 'q1w2e3r4', 'q1w2e3r4t5',
        'qweasdzxc', 'qwe123qwe', '123qweasd', 'qwer1234', 'asdf1234', 'a1b2c3d4', 'a1234567', 'a12345678', 'a123456789',
        '1a2b3c4d', 'aa123456', 'aa12345678', '123456aa', '1234qwer', '12qwaszx', '147258369', '123123123', '123321123',
        '12341234', '12344321', '123454321', '1234554321', '112233445566', '11223344', '1122334455', '147852369',
        '159357456', '741852963', '789456123', '987456321', '19841984', '20202020', '10203040', '12121212', '13131313',
        '69696969', '87654321', '987654321', '9876543210', '0987654321', '123456789a', '12345678a', '123456789q',
        'passpass', 'blink182', 'ncc1701d', 'rush2112', 'jesuschrist',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::isCommon($value)) {
            $fail('This password is one of the first that people guess. Please choose another one.');
        }
    }

    public static function isCommon(string $password): bool
    {
        $password = mb_strtolower(trim($password));

        // One character over and over, or a run of digits such as 1234567890.
        if (preg_match('/^(.)\1*$/u', $password) === 1 || str_contains('01234567890123456789', $password)) {
            return true;
        }

        if (in_array($password, self::OTHERS, true)) {
            return true;
        }

        foreach (self::WORDS as $word) {
            if (! str_starts_with($password, $word)) {
                continue;
            }

            $rest = substr($password, strlen($word));

            if (in_array($rest, self::ENDINGS, true) || $rest === $word || preg_match('/^(19|20)\d\d!?$/', $rest) === 1) {
                return true;
            }
        }

        return false;
    }
}
