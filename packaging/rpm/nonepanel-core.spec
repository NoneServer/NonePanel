%global debug_package %{nil}

Name:           nonepanel-core
Version:        0.1.0
Release:        0.1%{?devrel}%{?dist}
Summary:        NonePanel sunucu çekirdeği: NoneCore agent ve nonepanel CLI
License:        LicenseRef-Proprietary
URL:            https://noneserver.com
ExclusiveArch:  x86_64

# Go binary'leri core/build.sh ile önceden derlenir (statik, x86-64-v1).
Source0:        nonecore
Source1:        nonepanel
Source2:        preflight.sh
Source3:        10-home-quota.sh
Source4:        20-nonecore-pki.sh
Source5:        nonecore.service
Source6:        nonecore.json
Source7:        80-nonepanel.preset

BuildRequires:  systemd-rpm-macros
Requires:       openssl
Requires:       xfsprogs
Requires:       psmisc
Requires:       iproute
Requires:       NetworkManager
Requires:       policycoreutils
Requires:       curl
%{?systemd_requires}

%description
NonePanel hosting kontrol panelinin sunucu tarafı çekirdeği.
- NoneCore: root olarak çalışan, yalnızca beyaz listedeki işlemleri kabul eden agent
  (Unix socket + mTLS, audit log).
- nonepanel: sunucu yönetim komutu.
- Kurulum öncesi kontrol (preflight) ve installer adımları.

%prep
%build

%install
install -D -m 0755 %{SOURCE0} %{buildroot}%{_bindir}/nonecore
install -D -m 0755 %{SOURCE1} %{buildroot}%{_bindir}/nonepanel
install -D -m 0755 %{SOURCE2} %{buildroot}%{_libexecdir}/nonepanel/preflight.sh
install -D -m 0755 %{SOURCE3} %{buildroot}%{_libexecdir}/nonepanel/steps/10-home-quota.sh
install -D -m 0755 %{SOURCE4} %{buildroot}%{_libexecdir}/nonepanel/steps/20-nonecore-pki.sh
install -D -m 0644 %{SOURCE5} %{buildroot}%{_unitdir}/nonecore.service
install -D -m 0644 %{SOURCE7} %{buildroot}%{_presetdir}/80-nonepanel.preset
install -D -m 0640 %{SOURCE6} %{buildroot}%{_sysconfdir}/nonepanel/nonecore.json
install -d -m 0700 %{buildroot}%{_sysconfdir}/nonepanel/pki
install -d -m 0750 %{buildroot}%{_localstatedir}/log/nonepanel
install -d -m 0750 %{buildroot}%{_sharedstatedir}/nonepanel

%post
%systemd_post nonecore.service
if [ $1 -eq 1 ]; then
    # İlk kurulum: sertifikaları üret (idempotent) ve servisi başlat.
    %{_libexecdir}/nonepanel/steps/20-nonecore-pki.sh >/dev/null 2>&1 \
        || echo "UYARI: NoneCore sertifikaları üretilemedi: %{_libexecdir}/nonepanel/steps/20-nonecore-pki.sh"
    systemctl start nonecore.service >/dev/null 2>&1 || :
    echo "NonePanel çekirdeği kuruldu. Durum için: nonepanel status"
fi

%preun
%systemd_preun nonecore.service

%postun
%systemd_postun_with_restart nonecore.service
if [ $1 -eq 0 ]; then
    echo "Not: /etc/nonepanel/pki ve /var/log/nonepanel korunuyor (veri silinmez)."
fi

%files
%{_bindir}/nonecore
%{_bindir}/nonepanel
%dir %{_libexecdir}/nonepanel
%{_libexecdir}/nonepanel/preflight.sh
%dir %{_libexecdir}/nonepanel/steps
%{_libexecdir}/nonepanel/steps/10-home-quota.sh
%{_libexecdir}/nonepanel/steps/20-nonecore-pki.sh
%{_unitdir}/nonecore.service
%{_presetdir}/80-nonepanel.preset
%dir %attr(0711,root,root) %{_sysconfdir}/nonepanel
%dir %attr(0700,root,root) %{_sysconfdir}/nonepanel/pki
%config(noreplace) %attr(0640,root,root) %{_sysconfdir}/nonepanel/nonecore.json
%dir %attr(0750,root,root) %{_localstatedir}/log/nonepanel
%dir %attr(0750,root,root) %{_sharedstatedir}/nonepanel

%changelog
* Wed Dec 09 2026 NoneServer <noreply@noneserver.com> - 0.1.0-0.1
- İlk paket: NoneCore (system.info, php.list), nonepanel CLI, preflight, kota ve PKI adımları
