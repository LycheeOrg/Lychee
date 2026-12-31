# Adding an OAuth Provider

This guide explains how to add a new OAuth provider to Lychee, which uses the Laravel Socialite package along with the [Socialite Providers](https://socialiteproviders.com/) extensions.

## Step 1: Add the Provider Package

First, install the required Socialite Provider package via Composer. You can find available providers at [socialiteproviders.com](https://socialiteproviders.com/about/).

```bash
composer require socialiteproviders/[provider-name]
```

Replace `[provider-name]` with the name of the provider you want to add (e.g., `discord`, `gitlab`, etc.).

## Step 2: Update the Enum

Add the new provider to `app/Enum/OauthProvidersType.php`:

```php
enum OauthProvidersType: string
{
    use DecorateBackedEnum;

    // Existing providers
    case AMAZON = 'amazon';
    // ...
    // Add your new provider
    case NEW_PROVIDER = 'new-provider';
}
```

Use uppercase for the case name and lowercase with hyphens for the string value.

## Step 3: Update the Event Service Provider

Add the provider to the `EventServiceProvider.php` in the `$listen` array:

```php
protected $listen = [
    // ...
    SocialiteWasCalled::class => [
        // Existing providers
        AmazonExtendSocialite::class . '@handle',
        // ...
        // Add your new provider
        NewProviderExtendSocialite::class . '@handle',
    ],
];
```

Be sure to import the provider's class at the top of the file:

```php
use SocialiteProviders\NewProvider\NewProviderExtendSocialite;
```

Skip this step when the package registers its driver itself through an auto-discovered Laravel service provider (an `extra.laravel.providers` entry in its `composer.json`), as `socialiteproviders/openidconnect` does: listing its `ExtendSocialite` class here as well would register the driver twice. Leave a comment in the list instead, as for Mastodon and OpenID Connect.

## Step 4: Add Configuration to services.php

Add the configuration for your new provider in `config/services.php`:

```php
'new-provider' => [
    'client_id' => env('NEW_PROVIDER_CLIENT_ID'),
    'client_secret' => env('NEW_PROVIDER_CLIENT_SECRET'),
    'redirect' => env('NEW_PROVIDER_REDIRECT_URI', '/auth/new-provider/redirect'),
    // Add any additional provider-specific settings here
],
```

An issuer served by `socialiteproviders/openidconnect` is not configured here but as a connection of `config/oidc.php`: see [OpenID Connect (any provider)](#openid-connect-any-provider).

## Step 5: Update Environment Variables

Add the necessary environment variables to your `.env` file and equally important, the `.env.example`:

```
NEW_PROVIDER_CLIENT_ID=your_client_id
NEW_PROVIDER_CLIENT_SECRET=your_client_secret
NEW_PROVIDER_REDIRECT_URI=/auth/new-provider/redirect
```

You may need additional variables depending on the provider.

## Step 6: Update the Frontend

Add an icon for your provider in `resources/js/services/oauth-service.ts`:

```typescript
providerIcon(provider: App.Enum.OauthProvidersType): string {
    switch (provider) {
        // Existing cases...
        case "new-provider":
            return "fa-brands fa-new-provider"; // Use an appropriate Font Awesome icon
    }
}
```

## Step 7: Double check the Routes

The OAuth routes are already defined in `routes/web_v2.php`, but you need to ensure that your new provider is recognized by the route constraints. If your provider follows the standard pattern, it should work automatically since the routes use the `OauthProvidersType::values()` method to validate the provider name:

```php
Route::get('/auth/{provider}/redirect', [OauthController::class, 'redirected'])
    ->whereIn('provider', OauthProvidersType::values());
Route::get('/auth/{provider}/authenticate', [OauthController::class, 'authenticate'])
    ->name('oauth-authenticate')
    ->whereIn('provider', OauthProvidersType::values());
Route::get('/auth/{provider}/register', [OauthController::class, 'register'])
    ->name('oauth-register')
    ->whereIn('provider', OauthProvidersType::values());
```

## Step 8: Test Your Integration

1. Create an OAuth application at the provider's developer portal
2. Configure the provider with the correct redirect URI (should be `https://your-lychee-url/auth/{provider}/redirect`)
3. Add the credentials to your `.env` file
4. Test the authentication flow by visiting `https://your-lychee-url/auth/{provider}/authenticate`
5. Test the registration flow by visiting your profile page and using the registration link

## Common Issues

- **Redirect URI Issues**: Ensure the redirect URI configured at the provider matches exactly what you've set in your `.env` file
- **Scopes**: Some providers require specific scopes to access user information; check the provider's documentation
- **User Data Mapping**: Different providers return user data in different formats; you may need to adjust how user data is mapped
- **Authentication Flow**: Make sure the provider's class is correctly imported in the `EventServiceProvider.php` file

## Provider-Specific Notes

### Mastodon

Mastodon requires a domain configuration:

```php
'mastodon' => [
    'domain' => env('MASTODON_DOMAIN'),
    // Other settings...
],
```

### Keycloak, Authelia, Authentik, Kanidm, Pocket ID

These providers require a base URL:

```php
'keycloak' => [
    'base_url' => env('KEYCLOAK_BASE_URL'),
    'realms' => env('KEYCLOAK_REALM'),
    // Other settings...
],
```

### Kanidm

Kanidm enables PKCE by default. If you have explicitly disabled it, you can set
env var `KANIDM_ENABLE_PKCE` to `false`.

### Pocket ID

[Pocket ID](https://pocket-id.org/) uses `POCKETID_BASE_URL` (e.g. `https://id.example.com`, without a trailing path).
In Pocket ID, create an OIDC client with the callback URL `https://<your-lychee>/auth/pocketid/redirect`.
Lychee sends PKCE by default, which Pocket ID accepts whether or not PKCE is required on the client.
To disable it, set env var `POCKETID_USE_PKCE` to `false`.

### OpenID Connect (any provider)

The `oidc` provider ([socialiteproviders/openidconnect](https://socialiteproviders.com/OpenIDConnect/)) works with any identity provider that publishes an OpenID Connect discovery document, for example one with no dedicated package above.

- `OIDC_BASE_URL` is the issuer URL, e.g. `https://id.example.com/application/o/lychee`. Lychee appends `/.well-known/openid-configuration` to it. It must use `https`, except for `localhost` and other loopback hosts.
- Register the callback URL `https://<your-lychee>/auth/oidc/redirect` at the identity provider.
- Set `OIDC_CLIENT_ID` and `OIDC_CLIENT_SECRET`. In Docker, `OIDC_CLIENT_SECRET_FILE` can point to a secret file instead.

Lychee asks for the `openid email profile` scopes and sends PKCE, a nonce and a state. The `id_token` signature is checked against the provider's published keys (JWKS), and its issuer, audience, nonce and expiry are checked too. The user is identified by the `sub` claim. When Lychee creates the account on first login, the username is the `nickname` claim, else `name`, else `email`.

The package is configured as its documentation describes, in its own published file `config/oidc.php`, not in `config/services.php`. Each entry of `connections` there is one issuer and becomes a Socialite driver named `{driver_prefix}{connection}`. Lychee sets `driver_prefix` to an empty string, so the `oidc` connection is the `oidc` driver and the `OIDC` case of `OauthProvidersType`. The package's auto-discovered service provider registers the drivers and copies each connection to `services.{driver}`, so there is no entry in `EventServiceProvider.php`.

To offer a second issuer, add a connection to `config/oidc.php` (with its own env vars, and a `provider` key for the issuers the package knows: `entra`, `keycloak`, `auth0`, `okta`, `google`, `telegram`), then follow steps 2, 5 and 6 for it. Its name must differ from every provider of `config/services.php`.

## Internal Implementation Details

For developers who want to understand the OAuth implementation in Lychee:

- The OAuth authentication flow is handled by the `OauthController` class:
  - `authenticate()`: Initiates the OAuth login flow
  - `register()`: Allows a logged-in user to associate an OAuth provider with their account
  - `redirected()`: Handles the callback from the OAuth provider
  - `clear()`: Removes an OAuth association from a user account

- OAuth credentials are stored in the database and managed by the `OauthCredential` model

- The system uses Laravel's Socialite package with the SocialiteProviders extensions to handle the OAuth flows

- Authentication methods are configured in `AuthServiceProvider`, which determines available OAuth providers

## Related Documentation

- [Users and Authentication](../1-concepts/users.md) - Understanding user authentication in Lychee
- [System Features](../1-concepts/system.md) - OAuth credentials and SSO integration

---

*Last updated: December 31, 2026*
