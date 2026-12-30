"""Upload a folder over encrypted FTP. Called by deploy.sh.

    FTP_SERVER= FTP_USER= FTP_PASSWORD= python3 upload.py <folder> <ca bundle>

The server wants each file's connection to resume the TLS session of the login,
breaks off at the third one, and allows only a few logins at once. lftp and curl
trip over that, so this signs in again after every second file.
"""
import ftplib
import os
import ssl
import sys

FILES_PER_LOGIN = 2


class ResumingFTP(ftplib.FTP_TLS):
    def ntransfercmd(self, cmd, rest=None):
        conn, size = ftplib.FTP.ntransfercmd(self, cmd, rest)
        return self.context.wrap_socket(conn, server_hostname=self.host, session=self.sock.session), size


def connect(ca_bundle):
    context = ssl.create_default_context(cafile=ca_bundle)
    # With TLS 1.3 the session is not known yet when the first file is sent.
    context.maximum_version = ssl.TLSVersion.TLSv1_2
    ftp = ResumingFTP(os.environ["FTP_SERVER"], context=context, timeout=60)
    ftp.login(os.environ["FTP_USER"], os.environ["FTP_PASSWORD"])
    ftp.prot_p()
    return ftp


def main(folder, ca_bundle):
    ftp = connect(ca_bundle)
    files = []
    for path, folders, names in os.walk(folder):
        folders.sort()
        remote = os.path.relpath(path, folder).replace(os.sep, "/")
        if remote != ".":
            try:
                ftp.mkd(remote)
            except ftplib.error_perm:
                pass  # it is there already
        prefix = "" if remote == "." else remote + "/"
        files += [(os.path.join(path, name), prefix + name) for name in sorted(names)]
    for count, (local, remote) in enumerate(files):
        if count and count % FILES_PER_LOGIN == 0:
            ftp.quit()
            ftp = connect(ca_bundle)
        with open(local, "rb") as source:
            ftp.storbinary("STOR " + remote, source)
    ftp.quit()
    print("Uploaded", len(files), "files")


if __name__ == "__main__":
    main(sys.argv[1], sys.argv[2])
