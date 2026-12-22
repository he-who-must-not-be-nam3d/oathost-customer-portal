`DnsProvider` defines the provider-neutral interface for listing and mutating DNS records. `DnsProviderRegistry` resolves the implementation configured with `DNS_PROVIDER`.

No concrete provider is currently configured. The portal leaves DNS changes disabled until a provider has been chosen, its adapter has been implemented here, and its credentials are configured server-side. An adapter must verify the requested zone and record IDs against the provider account and must not report success until the provider confirms the operation.
