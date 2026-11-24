<?php
/**
 * Duble zamówień (grupy pakowania): klastry z wierszy kontaktowych — ten sam e-mail albo te same imię i nazwisko,
 * nazwa firmy, gdy imienia i nazwiska brak; wielkość liter i spacje bez znaczenia; bliźniaki w kolejności wierszy.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/class-pjo-duplicates.php';

$row = static fn ( int $id, string $email, string $first = '', string $last = '', string $company = '' ): array => array( 'id' => (string) $id, 'email' => $email, 'first_name' => $first, 'last_name' => $last, 'company' => $company );

$c = FotoZlecenia_Duplicates::build_clusters( array( $row( 30, 'Anna@Example.com ', 'Anna', 'Nowak' ), $row( 20, 'anna@example.com', 'Ania', 'Nowak' ), $row( 10, 'inna@example.com', 'Ewa', 'Kos' ) ) );
t_assert( 'ten sam e-mail (wielkość liter, spacje) → para dubli, powód „email”', $c, array( 30 => array( 'reason' => 'email', 'siblings' => array( 20 ) ), 20 => array( 'reason' => 'email', 'siblings' => array( 30 ) ) ) );

$c = FotoZlecenia_Duplicates::build_clusters( array( $row( 3, 'a@example.com', 'Anna', ' Nowak' ), $row( 2, 'b@example.com', 'ANNA', 'nowak' ), $row( 1, 'c@example.com', 'Anna', 'Nowak' ) ) );
t_assert( 'te same imię i nazwisko → wszyscy trzej, bliźniaki w kolejności wierszy, identyfikatory jako liczby', $c[3] ?? null, array( 'reason' => 'name', 'siblings' => array( 2, 1 ) ) );

$c = FotoZlecenia_Duplicates::build_clusters( array( $row( 5, 'x@example.com', 'Ola', 'Mazur' ), $row( 4, 'x@example.com', 'Ola', 'Mazur' ), $row( 3, 'y@example.com', 'Ola', 'Mazur' ) ) );
t_assert( 'e-mail i nazwisko naraz → powód „email+name”, bliźniacy z obu bez powtórek', $c[5] ?? null, array( 'reason' => 'email+name', 'siblings' => array( 4, 3 ) ) );

$c = FotoZlecenia_Duplicates::build_clusters( array( $row( 2, '', '', '', 'Przedszkole Motylek' ), $row( 1, '', '', '', 'przedszkole  motylek' ) ) );
t_assert( 'bez imienia i nazwiska → porównanie po nazwie firmy', array_keys( $c ), array( 2, 1 ) );

t_assert( 'error: puste e-maile i puste nazwiska nie łączą zamówień w dubel', FotoZlecenia_Duplicates::build_clusters( array( $row( 2, '' ), $row( 1, '' ) ) ), array() );
t_assert( 'error: różne osoby → brak klastrów', FotoZlecenia_Duplicates::build_clusters( array( $row( 2, 'a@example.com', 'Anna', 'Nowak' ), $row( 1, 'b@example.com', 'Ewa', 'Kos' ) ) ), array() );
t_assert( 'error: brak zamówień → brak klastrów', FotoZlecenia_Duplicates::build_clusters( array() ), array() );
