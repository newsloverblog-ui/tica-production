<?php

namespace App\Support;

/**
 * Nigerian states and their main cities and towns. The event builder offers
 * these as lists so the same place is always spelled the same way, and
 * tidy() maps older free-typed names ("owerri", " OWERRI ") onto them.
 */
class NigeriaLocations
{
  public const COUNTRY = 'Nigeria';

  public const STATES = [
    'Abia' => ['Umuahia', 'Aba', 'Ohafia', 'Arochukwu', 'Bende'],
    'Abuja (FCT)' => ['Abuja', 'Gwagwalada', 'Kubwa', 'Kuje', 'Bwari', 'Lugbe', 'Nyanya'],
    'Adamawa' => ['Yola', 'Jimeta', 'Mubi', 'Numan', 'Ganye'],
    'Akwa Ibom' => ['Uyo', 'Eket', 'Ikot Ekpene', 'Oron', 'Abak'],
    'Anambra' => ['Awka', 'Onitsha', 'Nnewi', 'Ekwulobia', 'Ihiala'],
    'Bauchi' => ['Bauchi', 'Azare', 'Misau', 'Jama\'are'],
    'Bayelsa' => ['Yenagoa', 'Brass', 'Ogbia', 'Sagbama'],
    'Benue' => ['Makurdi', 'Gboko', 'Otukpo', 'Katsina-Ala'],
    'Borno' => ['Maiduguri', 'Biu', 'Bama', 'Dikwa'],
    'Cross River' => ['Calabar', 'Ikom', 'Ogoja', 'Obudu', 'Ugep'],
    'Delta' => ['Asaba', 'Warri', 'Sapele', 'Ughelli', 'Agbor', 'Effurun'],
    'Ebonyi' => ['Abakaliki', 'Afikpo', 'Onueke'],
    'Edo' => ['Benin City', 'Auchi', 'Ekpoma', 'Uromi'],
    'Ekiti' => ['Ado-Ekiti', 'Ikere-Ekiti', 'Ijero-Ekiti', 'Ikole-Ekiti'],
    'Enugu' => ['Enugu', 'Nsukka', 'Agbani', 'Oji River', 'Udi'],
    'Gombe' => ['Gombe', 'Kumo', 'Billiri', 'Kaltungo'],
    'Imo' => ['Owerri', 'Orlu', 'Okigwe', 'Mbaise', 'Oguta'],
    'Jigawa' => ['Dutse', 'Hadejia', 'Gumel', 'Kazaure'],
    'Kaduna' => ['Kaduna', 'Zaria', 'Kafanchan', 'Kagoro'],
    'Kano' => ['Kano', 'Wudil', 'Gaya', 'Rano'],
    'Katsina' => ['Katsina', 'Daura', 'Funtua', 'Malumfashi'],
    'Kebbi' => ['Birnin Kebbi', 'Argungu', 'Yauri', 'Zuru'],
    'Kogi' => ['Lokoja', 'Okene', 'Idah', 'Kabba', 'Anyigba'],
    'Kwara' => ['Ilorin', 'Offa', 'Omu-Aran', 'Jebba'],
    'Lagos' => ['Lagos', 'Ikeja', 'Lekki', 'Victoria Island', 'Ikoyi', 'Surulere', 'Yaba', 'Ajah', 'Ikorodu', 'Epe', 'Badagry', 'Festac'],
    'Nasarawa' => ['Lafia', 'Keffi', 'Akwanga', 'Karu', 'Mararaba'],
    'Niger' => ['Minna', 'Bida', 'Suleja', 'Kontagora'],
    'Ogun' => ['Abeokuta', 'Ijebu-Ode', 'Sagamu', 'Ota', 'Ilaro'],
    'Ondo' => ['Akure', 'Ondo', 'Owo', 'Ikare'],
    'Osun' => ['Osogbo', 'Ile-Ife', 'Ilesa', 'Ede', 'Iwo'],
    'Oyo' => ['Ibadan', 'Ogbomoso', 'Oyo', 'Iseyin', 'Saki'],
    'Plateau' => ['Jos', 'Bukuru', 'Pankshin', 'Shendam'],
    'Rivers' => ['Port Harcourt', 'Obio-Akpor', 'Bonny', 'Omoku', 'Eleme'],
    'Sokoto' => ['Sokoto', 'Tambuwal', 'Wurno'],
    'Taraba' => ['Jalingo', 'Wukari', 'Bali', 'Takum'],
    'Yobe' => ['Damaturu', 'Potiskum', 'Gashua', 'Nguru'],
    'Zamfara' => ['Gusau', 'Kaura Namoda', 'Talata Mafara'],
  ];

  /** Other spellings people type for a state, mapped to the listed name. */
  private const STATE_ALIASES = ['fct' => 'Abuja (FCT)', 'abuja' => 'Abuja (FCT)', 'federal capital territory' => 'Abuja (FCT)'];

  public static function isNigeria(?string $country): bool
  {
    return $country === null || $country === '' || strcasecmp(trim($country), self::COUNTRY) === 0;
  }

  /** The listed spelling of a city, or the typed name with tidy spacing and capitals. */
  public static function city(?string $name): ?string
  {
    $clean = self::squash($name);
    if ($clean === '') {
      return $name === null ? null : '';
    }
    static $index = null;
    if ($index === null) {
      $index = [];
      foreach (self::STATES as $cities) {
        foreach ($cities as $city) {
          $index[mb_strtolower($city)] = $city;
        }
      }
    }

    return $index[mb_strtolower($clean)] ?? self::titleCase($clean);
  }

  /** The listed spelling of a state, or the typed name tidied the same way. */
  public static function state(?string $name): ?string
  {
    $clean = self::squash($name);
    if ($clean === '') {
      return $name === null ? null : '';
    }
    $key = mb_strtolower(preg_replace('/\s+state$/iu', '', $clean));
    if (isset(self::STATE_ALIASES[$key])) {
      return self::STATE_ALIASES[$key];
    }
    foreach (array_keys(self::STATES) as $state) {
      if (mb_strtolower($state) === $key) {
        return $state;
      }
    }

    return self::titleCase($clean);
  }

  private static function squash(?string $value): string
  {
    return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
  }

  /** "port harcourt" -> "Port Harcourt", "ado-ekiti" -> "Ado-Ekiti"; words already capitalised elsewhere are kept. */
  private static function titleCase(string $value): string
  {
    if ($value !== mb_strtolower($value) && $value !== mb_strtoupper($value)) {
      return $value;
    }

    return mb_convert_case(mb_strtolower($value), MB_CASE_TITLE, 'UTF-8');
  }
}
