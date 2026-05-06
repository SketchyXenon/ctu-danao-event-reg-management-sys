/* ============================================================
   ERMS — Passkey helpers
   Shared browser glue for WebAuthn registration and login.
   ============================================================ */

(function () {
  function base64UrlToUint8Array(base64Url) {
    if (!base64Url) return new Uint8Array();
    var base64 = base64Url.replace(/-/g, "+").replace(/_/g, "/");
    var pad = base64.length % 4;
    if (pad) base64 += "=".repeat(4 - pad);
    var raw = atob(base64);
    var out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out;
  }

  function uint8ArrayToBase64Url(buffer) {
    var bytes = buffer instanceof Uint8Array ? buffer : new Uint8Array(buffer || []);
    var binary = "";
    for (var i = 0; i < bytes.byteLength; i++) binary += String.fromCharCode(bytes[i]);
    return btoa(binary).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/g, "");
  }

  function normalizeCreationOptions(data) {
    if (!data || !data.publicKey) return data;
    var pk = data.publicKey;
    pk.challenge = base64UrlToUint8Array(pk.challenge);
    if (pk.user && pk.user.id) pk.user.id = base64UrlToUint8Array(pk.user.id);
    if (Array.isArray(pk.excludeCredentials)) {
      pk.excludeCredentials = pk.excludeCredentials.map(function (item) {
        item.id = base64UrlToUint8Array(item.id);
        return item;
      });
    }
    return data;
  }

  function normalizeRequestOptions(data) {
    if (!data || !data.publicKey) return data;
    var pk = data.publicKey;
    pk.challenge = base64UrlToUint8Array(pk.challenge);
    if (Array.isArray(pk.allowCredentials)) {
      pk.allowCredentials = pk.allowCredentials.map(function (item) {
        item.id = base64UrlToUint8Array(item.id);
        return item;
      });
    }
    return data;
  }

  function credentialToPayload(credential) {
    var response = credential.response || {};
    var payload = {
      id: credential.id,
      rawId: uint8ArrayToBase64Url(credential.rawId),
      credentialId: uint8ArrayToBase64Url(credential.rawId),
      type: credential.type,
    };

    if (response.clientDataJSON) {
      payload.clientDataJSON = uint8ArrayToBase64Url(response.clientDataJSON);
    }
    if (response.attestationObject) {
      payload.attestationObject = uint8ArrayToBase64Url(response.attestationObject);
    }
    if (response.authenticatorData) {
      payload.authenticatorData = uint8ArrayToBase64Url(response.authenticatorData);
    }
    if (response.signature) {
      payload.signature = uint8ArrayToBase64Url(response.signature);
    }
    if (response.userHandle) {
      payload.userHandle = uint8ArrayToBase64Url(response.userHandle);
    }
    return payload;
  }

  async function postJson(endpoint, payload) {
    var res = await fetch(endpoint, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        "Accept": "application/json",
      },
      body: JSON.stringify(payload),
    });

    var data = await res.json().catch(function () {
      return null;
    });

    if (!res.ok || !data || data.success === false) {
      var msg = (data && data.message) ? data.message : "Passkey request failed.";
      throw new Error(msg);
    }

    return data;
  }

  async function startRegistration(opts) {
    if (!window.PublicKeyCredential) {
      throw new Error("This browser does not support passkeys.");
    }

    var begin = await postJson(opts.endpoint, {
      action: "begin_register",
      csrf_token: opts.csrfToken || "",
      label: opts.label || "",
    });

    var credential = await navigator.credentials.create(
      normalizeCreationOptions(begin.options || {})
    );

    if (!credential) {
      throw new Error("Passkey registration was cancelled.");
    }

    var finish = await postJson(opts.endpoint, Object.assign({
      action: "finish_register",
      csrf_token: opts.csrfToken || "",
      label: opts.label || "",
    }, credentialToPayload(credential)));

    return finish;
  }

  async function startAuthentication(opts) {
    if (!window.PublicKeyCredential) {
      throw new Error("This browser does not support passkeys.");
    }

    var begin = await postJson(opts.endpoint, {
      action: "begin_login",
      csrf_token: opts.csrfToken || "",
      context: opts.context || "student",
    });

    var credential = await navigator.credentials.get(
      normalizeRequestOptions(begin.options || {})
    );

    if (!credential) {
      throw new Error("Passkey sign-in was cancelled.");
    }

    var finish = await postJson(opts.endpoint, Object.assign({
      action: "finish_login",
      csrf_token: opts.csrfToken || "",
      context: opts.context || "student",
    }, credentialToPayload(credential)));

    return finish;
  }

  window.ERMSPasskeys = {
    startRegistration: startRegistration,
    startAuthentication: startAuthentication,
    base64UrlToUint8Array: base64UrlToUint8Array,
    uint8ArrayToBase64Url: uint8ArrayToBase64Url,
  };
})();
