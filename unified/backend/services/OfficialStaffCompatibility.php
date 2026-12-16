<?php
declare(strict_types=1);
require_once __DIR__.'/kyc/RegistrationRuntimeConfiguration.php';
require_once __DIR__.'/BasicRegistrationProductionPolicy.php';

/** Narrow compatibility for the observed existing admin. Not resident KYC,
 * financial authority, session authentication or a user/account mutation.
 */
final class OfficialStaffCompatibility
{
    public static function matches(int $actor,array $row,array $preserved):bool
    {
        return $actor===1&&$preserved===[1=>'unverified']
            &&($row['role']??null)==='admin'&&($row['verification_status']??null)==='unverified';
    }
    public static function fromConfiguration(array $c):Closure
    {
        return static function(int $actor,array $row)use($c):bool{
            // Changing from the admitted core release to admitted basic manual
            // registration must retain the same narrowly bound legacy staff
            // access to existing services. This never grants identity-review or
            // financial permissions; their independent checks remain required.
            if((!CoreReleasePolicy::active($c)&&!BasicRegistrationProductionPolicy::active($c))
                ||!self::matches($actor,$row,$c['preserved_admin_statuses']??[]))return false;
            RegistrationReleaseAdmission::verify($c);
            return true;
        };
    }
}
