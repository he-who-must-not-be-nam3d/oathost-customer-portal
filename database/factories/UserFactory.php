<?php

namespace Database\Factories;

use App\Enums\AccountStatus;
use App\Enums\ProvisioningStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstname = fake()->firstName();
        $lastname = fake()->lastName();

        return [
            'name' => $firstname.' '.$lastname,
            'firstname' => $firstname,
            'lastname' => $lastname,
            'companyname' => null,
            'address1' => null,
            'address2' => null,
            'city' => null,
            'state' => null,
            'postcode' => null,
            'country' => null,
            'phonenumber' => null,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'status' => AccountStatus::Active,
            'google_id' => null,
            'whmcs_customer_id' => null,
            'whmcs_provisioning_status' => ProvisioningStatus::PendingDetails,
            'whmcs_provisioned_at' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AccountStatus::Disabled,
        ]);
    }

    public function withAccountDetails(): static
    {
        return $this->state(fn (array $attributes) => [
            'companyname' => fake()->company(),
            'address1' => fake()->streetAddress(),
            'city' => fake()->city(),
            'state' => fake()->state(),
            'postcode' => fake()->postcode(),
            'country' => 'US',
            'phonenumber' => fake()->e164PhoneNumber(),
        ]);
    }

    public function provisioned(): static
    {
        return $this->state(fn (array $attributes) => [
            'whmcs_customer_id' => fake()->numberBetween(1000, 999999),
            'whmcs_provisioning_status' => ProvisioningStatus::Provisioned,
            'whmcs_provisioned_at' => now(),
        ]);
    }
}
