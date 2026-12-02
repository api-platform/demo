"use client";

import {useEffect, useState} from "react";

import {authClient} from "../lib/auth-client";

export const useSession = authClient.useSession;

export function useAccessToken() {
  const session = authClient.useSession();
  const [accessToken, setAccessToken] = useState<string | null>(null);

  useEffect(() => {
    if (!session.data) {
      return;
    }

    let cancelled = false;
    (async () => {
      try {
        // getAccessToken selects the account by its Better Auth row id, so resolve it from the provider first
        const accounts = await authClient.listAccounts();
        const account = accounts.data?.find(({providerId}) => providerId === "keycloak");
        const result = account
          ? await authClient.getAccessToken({accountId: account.id})
          : null;
        if (!cancelled) {
          setAccessToken(result?.data?.accessToken ?? null);
        }
      } catch {
        if (!cancelled) {
          setAccessToken(null);
        }
      }
    })();

    return () => { cancelled = true; };
  }, [session.data]);

  return {
    accessToken: session.data ? accessToken : null,
    session: session.data,
    isPending: session.isPending,
    error: session.error,
  };
}

export async function signInWithKeycloak(callbackURL?: string) {
  await authClient.signIn.social({
    provider: "keycloak",
    callbackURL: callbackURL ?? window.location.href,
  });
}

export function signOutWithKeycloak(redirectUri?: string) {
  // Server-side route retrieves idToken from account, revokes session, and redirects to Keycloak logout
  // A route handler redirecting off-site needs a full page load: client-side navigation cannot follow it
  // eslint-disable-next-line @next/next/no-location-assign-relative-destination
  window.location.href = `/api/auth/keycloak-logout?post_logout_redirect_uri=${encodeURIComponent(redirectUri ?? `${window.location.origin}/books`)}`;
}
