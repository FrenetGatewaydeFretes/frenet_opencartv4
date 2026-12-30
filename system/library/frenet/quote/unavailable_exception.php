<?php
namespace Frenet\Quote;

/**
 * Quote not obtained after every attempt or refused by the Frenet API; the buyer sees only that Frenet is unavailable.
 */
class UnavailableException extends Exception {}
