<?php

namespace Tests\Feature;

use App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Celular de outro país: o número confirmado é o que a pessoa digitou, e editar o cadastro não mexe nele. */
class ForeignPhoneTest extends TestCase
{
    use SendsEnvelopes;

    /** O de Singapura tem 10 dígitos com o código do país, como um brasileiro com DDD. */
    #[TestWith(['+351 912 345 678', '351912345678'])]
    #[TestWith(['+65 8123 4567', '6581234567'])]
    #[TestWith(['(11) 98765-4321', '5511987654321'])]
    public function test_the_confirmed_number_is_the_one_typed(string $typed, string $stored): void
    {
        $this->whatsappReady();
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('phone.send'), ['phone' => $typed, 'channel' => 'whatsapp'])->assertSessionHasNoErrors();
        preg_match('/\b\d{6}\b/', (string) $this->whatsappTexts()->last(), $code);
        $this->post(route('phone.verify'), ['code' => $code[0]])->assertSessionHasNoErrors();

        $this->assertSame($stored, $user->fresh()->phone);
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    /** O campo devolve o número de fora com o "+" na frente (lib/phone.ts, phoneFieldValue). */
    #[TestWith(['+351912345678', '351912345678'])]
    #[TestWith(['+6581234567', '6581234567'])]
    #[TestWith(['5511987654321', '5511987654321'])]
    public function test_editing_a_person_keeps_the_number_and_its_confirmation(string $field, string $stored): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'phone' => $stored, 'phone_verified_at' => now()]);
        $this->assertSame($stored, $user->fresh()->phone);

        $this->actingAs($admin)->put(route('settings.users.update', $user), ['name' => 'Outro nome', 'email' => $user->email, 'role' => 'sender', 'status' => 'blocked', 'phone' => $field])->assertSessionHasNoErrors();
        $this->assertSame(['Outro nome', 'blocked', $stored, true], [$user->fresh()->name, $user->fresh()->status, $user->fresh()->phone, (bool) $user->fresh()->phone_verified_at]);

        $this->actingAs(User::factory()->superadmin()->create())
            ->put(route('superadmin.users.update', $user), ['name' => 'Mais um nome', 'email' => $user->email, 'account_id' => $user->account_id, 'role' => 'sender', 'status' => 'active', 'phone' => $field])->assertSessionHasNoErrors();
        $this->assertSame(['Mais um nome', $stored, true], [$user->fresh()->name, $user->fresh()->phone, (bool) $user->fresh()->phone_verified_at]);
    }

    /** Sem o "+", dez ou onze dígitos são de um celular daqui, com DDD, em todo formulário que grava o celular de alguém. */
    public function test_a_number_typed_without_the_country_is_from_here(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->put(route('settings.phone.update'), ['phone' => '11987654321'])->assertSessionHasNoErrors();
        $this->assertSame('5511987654321', $admin->fresh()->phone);

        $other = User::factory()->create(['account_id' => $admin->account_id]);
        $this->put(route('settings.users.update', $other), ['name' => $other->name, 'email' => $other->email, 'role' => 'sender', 'status' => 'active', 'phone' => '1132654321'])->assertSessionHasNoErrors();
        $this->assertSame('551132654321', $other->fresh()->phone);

        $this->actingAs(User::factory()->superadmin()->create());
        $person = ['name' => 'Bia', 'role' => 'sender', 'password' => 'segredo1', 'account_id' => $admin->account_id, 'phone' => '11987654322'];
        $this->post(route('superadmin.users.store'), ['email' => 'bia@example.com'] + $person)->assertSessionHasNoErrors();
        $this->put(route('superadmin.users.update', $other), ['email' => $other->email, 'status' => 'active'] + $person)->assertSessionHasNoErrors();
        $this->post(route('superadmin.team.store'), ['email' => 'caio@example.com'] + $person)->assertSessionHasNoErrors();
        $this->post(route('superadmin.accounts.store'), ['name' => 'Conta nova', 'admin_name' => 'Davi', 'admin_email' => 'davi@example.com', 'admin_password' => 'segredo1', 'admin_phone' => '11987654322'])->assertSessionHasNoErrors();
        $this->assertSame(4, User::where('phone', '5511987654322')->count());
    }
}
