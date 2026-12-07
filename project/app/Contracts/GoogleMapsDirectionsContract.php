<?php

namespace App\Contracts;

interface GoogleMapsDirectionsContract {
    /** @return array{legs: list<array>}|null */
    public function getDirectionsForTrip(int $tripId): ?array;
}
