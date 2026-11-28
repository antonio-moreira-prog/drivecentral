//! Senha que criptografa o rclone.conf.
//!
//! Gerada aleatoriamente na primeira execução e guardada protegida pelo
//! Windows DPAPI (escopo do usuário atual) em
//! `%LOCALAPPDATA%\DriveCentral\secrets\rclone-config.dpapi`.
//! Só pode ser aberta pelo mesmo usuário do Windows neste computador.
//! Fica FORA da pasta montada nos containers.

use std::fs;
use std::path::Path;

const FILE_NAME: &str = "rclone-config.dpapi";

pub fn rclone_config_password(secrets_dir: &Path) -> Result<String, String> {
    fs::create_dir_all(secrets_dir).map_err(|e| format!("Não foi possível criar a pasta de segredos: {e}"))?;
    let file = secrets_dir.join(FILE_NAME);

    if file.exists() {
        let blob = fs::read(&file).map_err(|e| format!("Não foi possível ler o segredo protegido: {e}"))?;
        let plain = dpapi::unprotect(&blob)?;
        return String::from_utf8(plain).map_err(|_| "Segredo protegido corrompido.".to_string());
    }

    let mut raw = [0u8; 32];
    getrandom::fill(&mut raw).map_err(|e| format!("Gerador aleatório indisponível: {e}"))?;
    let password: String = raw.iter().map(|b| format!("{b:02x}")).collect();

    let blob = dpapi::protect(password.as_bytes())?;
    let tmp = secrets_dir.join(format!("{FILE_NAME}.tmp"));
    fs::write(&tmp, blob).map_err(|e| format!("Não foi possível gravar o segredo protegido: {e}"))?;
    fs::rename(&tmp, &file).map_err(|e| format!("Não foi possível gravar o segredo protegido: {e}"))?;

    Ok(password)
}

#[cfg(windows)]
mod dpapi {
    use std::ptr;
    use windows_sys::Win32::Foundation::{LocalFree, HLOCAL};
    use windows_sys::Win32::Security::Cryptography::{
        CryptProtectData, CryptUnprotectData, CRYPTPROTECT_UI_FORBIDDEN, CRYPT_INTEGER_BLOB,
    };

    fn to_vec(blob: &CRYPT_INTEGER_BLOB) -> Vec<u8> {
        let data = unsafe { std::slice::from_raw_parts(blob.pbData, blob.cbData as usize) }.to_vec();
        unsafe { LocalFree(blob.pbData as HLOCAL) };
        data
    }

    pub fn protect(data: &[u8]) -> Result<Vec<u8>, String> {
        let input = CRYPT_INTEGER_BLOB { cbData: data.len() as u32, pbData: data.as_ptr() as *mut u8 };
        let mut output = CRYPT_INTEGER_BLOB { cbData: 0, pbData: ptr::null_mut() };
        let description: Vec<u16> = "Drive Central rclone.conf".encode_utf16().chain(std::iter::once(0)).collect();

        let ok = unsafe {
            CryptProtectData(
                &input,
                description.as_ptr(),
                ptr::null(),
                ptr::null(),
                ptr::null(),
                CRYPTPROTECT_UI_FORBIDDEN,
                &mut output,
            )
        };

        if ok == 0 {
            return Err("O Windows não conseguiu proteger o segredo (DPAPI).".into());
        }

        Ok(to_vec(&output))
    }

    pub fn unprotect(data: &[u8]) -> Result<Vec<u8>, String> {
        let input = CRYPT_INTEGER_BLOB { cbData: data.len() as u32, pbData: data.as_ptr() as *mut u8 };
        let mut output = CRYPT_INTEGER_BLOB { cbData: 0, pbData: ptr::null_mut() };

        let ok = unsafe {
            CryptUnprotectData(
                &input,
                ptr::null_mut(),
                ptr::null(),
                ptr::null(),
                ptr::null(),
                CRYPTPROTECT_UI_FORBIDDEN,
                &mut output,
            )
        };

        if ok == 0 {
            return Err(
                "Não foi possível abrir o segredo protegido. Ele pertence a outro usuário do Windows ou a outro computador."
                    .into(),
            );
        }

        Ok(to_vec(&output))
    }
}

#[cfg(not(windows))]
mod dpapi {
    pub fn protect(_: &[u8]) -> Result<Vec<u8>, String> {
        Err("DPAPI disponível apenas no Windows.".into())
    }

    pub fn unprotect(_: &[u8]) -> Result<Vec<u8>, String> {
        Err("DPAPI disponível apenas no Windows.".into())
    }
}

#[cfg(all(test, windows))]
mod tests {
    use super::*;

    #[test]
    fn dpapi_roundtrip_and_persistence() {
        let dir = std::env::temp_dir().join(format!("dc-secret-test-{}", std::process::id()));
        let first = rclone_config_password(&dir).unwrap();
        let second = rclone_config_password(&dir).unwrap();
        assert_eq!(first, second);
        assert_eq!(first.len(), 64);

        // O arquivo em disco não contém a senha em texto claro.
        let raw = std::fs::read(dir.join(FILE_NAME)).unwrap();
        assert!(!raw.windows(first.len()).any(|w| w == first.as_bytes()));

        let _ = std::fs::remove_dir_all(dir);
    }
}
