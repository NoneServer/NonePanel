Name:           nonepanel-release
Version:        10
Release:        0.1%{?devrel}%{?dist}
Summary:        NonePanel paket deposu tanımı ve GPG anahtarı
License:        LicenseRef-Proprietary
URL:            https://noneserver.com
BuildArch:      noarch

Source0:        nonepanel.repo
Source1:        RPM-GPG-KEY-nonepanel

%description
NonePanel deposunu (repo.noneserver.com) ve paket imza anahtarını sisteme ekler.
get.noneserver.com kurulum betiği bu paketi kurar.

%prep
%build

%install
install -D -m 0644 %{SOURCE0} %{buildroot}%{_sysconfdir}/yum.repos.d/nonepanel.repo
install -D -m 0644 %{SOURCE1} %{buildroot}%{_sysconfdir}/pki/rpm-gpg/RPM-GPG-KEY-nonepanel

%files
%config(noreplace) %{_sysconfdir}/yum.repos.d/nonepanel.repo
%{_sysconfdir}/pki/rpm-gpg/RPM-GPG-KEY-nonepanel

%changelog
* Wed Dec 09 2026 NoneServer <noreply@noneserver.com> - 10-0.1
- İlk sürüm
