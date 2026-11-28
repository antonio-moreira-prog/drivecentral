//! Remove segredos de logs antes de exibi-los ou salvá-los no diagnóstico.

use regex::Regex;
use std::sync::OnceLock;

fn patterns() -> &'static [(Regex, &'static str)] {
    static P: OnceLock<Vec<(Regex, &'static str)>> = OnceLock::new();
    P.get_or_init(|| {
        [
            (r#"(?i)\{[^{}]*"(access_token|refresh_token)"[^{}]*\}"#, "{[TOKEN REMOVIDO]}"),
            (r#"(?i)"(access_token|refresh_token|id_token|client_secret)"\s*:\s*"[^"]*""#, "\"$1\":\"[REMOVIDO]\""),
            (r"(?i)\b(token|client_secret|client_id|password|passwd|pass|app_key|requirepass)\s*[=:]\s*\S+", "$1=[REMOVIDO]"),
            (r"ya29\.[0-9A-Za-z\-_\.]+", "[TOKEN REMOVIDO]"),
            (r"\b1//[0-9A-Za-z\-_]+", "[TOKEN REMOVIDO]"),
            (r"GOCSPX-[0-9A-Za-z\-_]+", "[REMOVIDO]"),
            (r"base64:[A-Za-z0-9+/=]{20,}", "base64:[REMOVIDO]"),
            (r"(?i)([?&](code|state)=)[^&\s]+", "$1[REMOVIDO]"),
            (r"(?i)(-p|--password=)\S+", "$1[REMOVIDO]"),
        ]
        .into_iter()
        .map(|(re, rep)| (Regex::new(re).expect("regex válida"), rep))
        .collect()
    })
}

pub fn clean(text: &str) -> String {
    let mut out = text.to_string();
    for (re, rep) in patterns() {
        out = re.replace_all(&out, *rep).into_owned();
    }
    out
}

#[cfg(test)]
mod tests {
    use super::clean;

    #[test]
    fn removes_tokens_and_secrets() {
        let s = clean(r#"token = {"access_token":"ya29.abc","refresh_token":"1//0gXYZ"} client_secret=GOCSPX-x APP_KEY=base64:QUJDREVGR0hJSktMTU5PUFFSU1RVVg== http://127.0.0.1:53682/?state=s&code=4/0Ab"#);
        assert!(!s.contains("ya29."));
        assert!(!s.contains("1//0g"));
        assert!(!s.contains("GOCSPX"));
        assert!(!s.contains("QUJDREVG"));
        assert!(!s.contains("4/0Ab"));
    }
}
